<?php

declare(strict_types=1);

use Capibr\ChaveNfe\ChaveNfe;
use Capibr\ChaveNfe\ChaveNfeInfo;
use Capibr\Core\Contracts\DocumentMeta;
use Capibr\Core\Contracts\ReasonCode;
use Capibr\Core\Exceptions\ValidationException;
use Capibr\Core\Support\Random;

/** The worked example of the MOC (Manual de Orientação do Contribuinte) of NF-e and NFC-e. */
const NFE_MOC = '52060433009911002506550120000007800267301615';
const NFE_MODELS = ['55', '57', '58', '62', '63', '64', '65', '66', '67', '75', '76', '99'];

afterEach(function () {
    Random::useSource(null);
});

/**
 * Makes Random::randomInt() return, in order, the low ('min') or high ('max') end of the
 * range it is asked for, then fall back to random_int().
 *
 * @param list<'min'|'max'> $ends
 */
function nfeDraw(array $ends): void
{
    $calls = new ArrayObject();
    Random::useSource(function (int $min, int $max) use ($ends, $calls): int {
        $i = count($calls);
        $calls->append($i);

        return match ($ends[$i] ?? null) {
            'min' => $min,
            'max' => $max,
            default => random_int($min, $max),
        };
    });
}

describe(ChaveNfe::class, function () {
    it('validates the worked example of the MOC', function () {
        expect(ChaveNfe::isValidValue(NFE_MOC))->toBeTrue()
            ->and(ChaveNfe::validateValue(NFE_MOC)->meta)->toEqual(new DocumentMeta(uf: 'GO', type: 'nfe', isAlphanumeric: false))
            ->and(ChaveNfe::parseValue(NFE_MOC))->toBeInstanceOf(ChaveNfeInfo::class);
    });

    it('removes each separator: ASCII whitespace, dot, slash and hyphen', function () {
        foreach (["\t", "\n", "\v", "\f", "\r", ' ', '.', '/', '-'] as $sep) {
            $value = substr(NFE_MOC, 0, 4) . $sep . substr(NFE_MOC, 4, 16) . $sep . substr(NFE_MOC, 20);
            expect(ChaveNfe::stripValue($value))->toBe(NFE_MOC);
        }
    });

    it('keeps any other character, so that it is reported as invalid_format', function () {
        foreach (['_', ',', '\\', "\0", "\u{a0}", "\u{feff}"] as $other) {
            $value = substr(NFE_MOC, 0, 43) . $other;
            expect(ChaveNfe::stripValue($value))->toBe($value);
        }
    });

    it('uppercases ASCII letters only', function () {
        expect(ChaveNfe::stripValue('ab'))->toBe('AB')
            ->and(ChaveNfe::stripValue('é'))->toBe('é')
            ->and(ChaveNfe::stripValue('ß'))->toBe('ß');
    });

    it('counts the length in UTF-8 bytes', function () {
        expect(ChaveNfe::validateValue(substr(NFE_MOC, 0, 42) . 'é')->reason)->toBe(ReasonCode::InvalidFormat)
            ->and(ChaveNfe::validateValue(substr(NFE_MOC, 0, 43) . 'é')->reason)->toBe(ReasonCode::WrongLength);
    });

    it('throws a ValidationException with the reason from validateOrFail()', function () {
        (new ChaveNfe(NFE_MOC))->validateOrFail();
        try {
            (new ChaveNfe('123'))->validateOrFail();
            $this->fail('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->document)->toBe('chave-nfe')
                ->and($e->reason)->toBe(ReasonCode::WrongLength);
        }
    });

    it('honours the allow and deny lists; parse() reads the key itself', function () {
        expect((new ChaveNfe(NFE_MOC))->denyList([ChaveNfe::formatValue(NFE_MOC)])->validate()->reason)->toBe(ReasonCode::Denied)
            ->and((new ChaveNfe(NFE_MOC))->denyList([NFE_MOC])->parse()?->uf)->toBe('GO');
        $allowed = (new ChaveNfe('abc'))->allowList(['ABC']);
        expect($allowed->validate()->valid)->toBeTrue()
            ->and($allowed->validate()->normalized)->toBe('ABC')
            ->and($allowed->validate()->meta)->toBeNull()
            ->and($allowed->parse())->toBeNull();
    });

    it('masks only 44 letters and digits', function () {
        expect(ChaveNfe::formatValue(strtolower(NFE_MOC)))->toBe('5206 0433 0099 1100 2506 5501 2000 0007 8002 6730 1615')
            ->and(ChaveNfe::formatValue(substr(NFE_MOC, 0, 43)))->toBe(substr(NFE_MOC, 0, 43))
            ->and(ChaveNfe::formatValue(substr(NFE_MOC, 0, 43) . '_'))->toBe(substr(NFE_MOC, 0, 43) . '_')
            ->and(ChaveNfe::formatValue(NFE_MOC . '0'))->toBe(NFE_MOC . '0')
            ->and(ChaveNfe::formatValue('_' . NFE_MOC))->toBe('_' . NFE_MOC);
    });

    it('decodes the state of each of the 27 IBGE codes', function () {
        $ufs = [
            '11' => 'RO', '12' => 'AC', '13' => 'AM', '14' => 'RR', '15' => 'PA', '16' => 'AP', '17' => 'TO',
            '21' => 'MA', '22' => 'PI', '23' => 'CE', '24' => 'RN', '25' => 'PB', '26' => 'PE', '27' => 'AL',
            '28' => 'SE', '29' => 'BA', '31' => 'MG', '32' => 'ES', '33' => 'RJ', '35' => 'SP', '41' => 'PR',
            '42' => 'SC', '43' => 'RS', '50' => 'MS', '51' => 'MT', '52' => 'GO', '53' => 'DF',
        ];
        $seen = [];
        for ($i = 0; count($seen) < 27 && $i < 20_000; $i++) {
            $result = ChaveNfe::validateValue(ChaveNfe::generate());
            $code = substr($result->normalized, 0, 2);
            expect($result->meta?->uf)->toBe($ufs[$code]);
            $seen[$code] = true;
        }
        expect($seen)->toHaveCount(27);
    });

    it('generates valid keys of every model (50 samples each)', function () {
        foreach (NFE_MODELS as $model) {
            for ($i = 0; $i < 50; $i++) {
                $info = ChaveNfe::parseValue(ChaveNfe::generate($model));
                expect($info?->model)->toBe($model)
                    ->and($info?->issuerType)->toBe('cnpj')
                    ->and($info?->month)->toBeGreaterThanOrEqual(1)
                    ->and($info?->month)->toBeLessThanOrEqual(12);
            }
        }
    });

    it('generates an unformatted key with a numeric CNPJ by default', function () {
        for ($i = 0; $i < 20; $i++) {
            expect(ChaveNfe::generate())->toMatch('/^\d{20}55\d{22}$/D');
        }
        expect(ChaveNfe::generate('65', true))->toMatch('/^(\d{4} ){10}\d{4}$/D');
    });

    it('generates keys with an alphanumeric CNPJ when asked', function () {
        for ($i = 0; $i < 50; $i++) {
            $result = ChaveNfe::validateValue(ChaveNfe::generate('55', false, true));
            expect($result->valid)->toBeTrue()
                ->and($result->meta?->isAlphanumeric)->toBeTrue();
        }
    });

    it('draws the state and the month from their whole ranges', function () {
        nfeDraw(['min', 'min', 'min', 'min']);
        expect(ChaveNfe::generate())->toStartWith('110001');
        nfeDraw(['max', 'max', 'max', 'max']);
        expect(ChaveNfe::generate())->toStartWith('539912');
    });

    it('throws an InvalidArgumentException for an unknown model', function () {
        ChaveNfe::generate('01');
    })->throws(InvalidArgumentException::class, 'Unknown model: 01');
});
