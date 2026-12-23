<?php

declare(strict_types=1);

namespace Capibr\ChaveNfe;

use Capibr\Cnpj\Cnpj;
use Capibr\Core\Contracts\AbstractValidatableDocument;
use Capibr\Core\Contracts\DocumentMeta;
use Capibr\Core\Contracts\ReasonCode;
use Capibr\Core\Contracts\ValidationResult;
use Capibr\Core\Support\Random;
use Capibr\Cpf\Cpf;

/**
 * Validates, formats, decodes and generates the 44-character access key (chave de acesso)
 * of NF-e, NFC-e, CT-e, CT-e OS, MDF-e, BP-e, GTV-e, NF3e, NFCom, NFAg, NFGas and DC-e.
 *
 * Checks the length, the characters (letters only in the 12 first positions of the issuer's
 * CNPJ, as the alphanumeric CNPJ allows), the state, the month, the model, the check digit
 * (module 11) and the issuer's CNPJ (through capibr/cnpj) or CPF (through capibr/cpf).
 *
 * Use it as an object (`(new ChaveNfe($value))->validate()`, with allow and deny lists)
 * or through the static shortcuts, which mirror the TypeScript helpers:
 *
 * | PHP                                    | TypeScript                     |
 * | -------------------------------------- | ------------------------------ |
 * | `ChaveNfe::validateValue($v)`          | `validate(v)`                  |
 * | `ChaveNfe::isValidValue($v)`           | `isValid(v)`                   |
 * | `ChaveNfe::formatValue($v)`            | `format(v)`                    |
 * | `ChaveNfe::stripValue($v)`             | `strip(v)`                     |
 * | `ChaveNfe::generate($model, $f, $a)`   | `generate(model, f, a)`        |
 * | `ChaveNfe::parseValue($v)`             | `parse(v)`                     |
 *
 * @api
 */
final class ChaveNfe extends AbstractValidatableDocument
{
    /** IBGE codes of the 27 federative units. */
    private const UFS = [
        '11' => 'RO', '12' => 'AC', '13' => 'AM', '14' => 'RR', '15' => 'PA', '16' => 'AP', '17' => 'TO',
        '21' => 'MA', '22' => 'PI', '23' => 'CE', '24' => 'RN', '25' => 'PB', '26' => 'PE', '27' => 'AL',
        '28' => 'SE', '29' => 'BA', '31' => 'MG', '32' => 'ES', '33' => 'RJ', '35' => 'SP', '41' => 'PR',
        '42' => 'SC', '43' => 'RS', '50' => 'MS', '51' => 'MT', '52' => 'GO', '53' => 'DF',
    ];

    /**
     * The document models whose access key has this layout, with their name, short identifier
     * and the size of the numeric code: 8 (cNF after tpEmis), 7 (nSiteAutoriz, then the code) or
     * 6 (DC-e: tpEmit, nSiteAutoriz, then the code).
     */
    private const MODELS = [
        '55' => ['NF-e', 'nfe', 8],
        '57' => ['CT-e', 'cte', 8],
        '58' => ['MDF-e', 'mdfe', 8],
        '62' => ['NFCom', 'nfcom', 7],
        '63' => ['BP-e', 'bpe', 8],
        '64' => ['GTV-e', 'gtve', 8],
        '65' => ['NFC-e', 'nfce', 8],
        '66' => ['NF3e', 'nf3e', 7],
        '67' => ['CT-e OS', 'cteos', 8],
        '75' => ['NFAg', 'nfag', 7],
        '76' => ['NFGas', 'nfgas', 7],
        '99' => ['DC-e', 'dce', 6],
    ];

    /** Validates $value; meta carries the state (uf), the model (type) and isAlphanumeric. */
    public static function validateValue(string $value): ValidationResult
    {
        return (new self($value))->validate();
    }

    /** True when $value is a valid access key (with or without separators). */
    public static function isValidValue(string $value): bool
    {
        return (new self($value))->isValid();
    }

    /** Groups the 44 characters in blocks of 4; anything else comes back without separators. */
    public static function formatValue(string $value): string
    {
        return (new self($value))->format();
    }

    /** Removes the separators (spaces, '.', '/' and '-') and uppercases the letters. */
    public static function stripValue(string $value): string
    {
        return (new self($value))->strip();
    }

    /** The decoded fields of a valid key (state, date, issuer, model, series, number), else null. */
    public static function parseValue(string $value): ?ChaveNfeInfo
    {
        return (new self($value))->parse();
    }

    /**
     * Generates a valid access key.
     *
     * @param string $model The model code ('55', NF-e, by default).
     * @param bool $formatted When true, returns the key in groups of 4 characters.
     * @param bool $alphanumeric When true, the issuer is an alphanumeric CNPJ.
     *
     * @throws \InvalidArgumentException When $model is not one of the known models.
     */
    public static function generate(string $model = '55', bool $formatted = false, bool $alphanumeric = false): string
    {
        if (!array_key_exists($model, self::MODELS)) {
            throw new \InvalidArgumentException("Unknown model: {$model}");
        }
        $ufs = array_keys(self::UFS);
        $body = $ufs[Random::randomInt(0, count($ufs) - 1)]
            . Random::randomDigits(2)
            . str_pad((string) Random::randomInt(1, 12), 2, '0', STR_PAD_LEFT)
            . Cnpj::generate(false, $alphanumeric)
            . $model
            . Random::randomDigits(21);
        $key = $body . self::checkDigit($body);

        return $formatted ? (new self($key))->format() : $key;
    }

    /** The decoded fields of a valid key, or null. The allow and deny lists are not consulted. */
    public function parse(): ?ChaveNfeInfo
    {
        if ($this->doValidate() !== null) {
            return null;
        }
        $value = $this->sanitize($this->raw);
        /** @var 'cnpj'|'cpf' $issuerType */
        $issuerType = self::issuerType($value);
        $model = substr($value, 20, 2);
        [$modelName, $modelType, $codeSize] = self::MODELS[$model];

        return new ChaveNfeInfo(
            uf: self::UFS[substr($value, 0, 2)],
            ufCode: substr($value, 0, 2),
            year: (int) ('20' . substr($value, 2, 2)),
            month: (int) substr($value, 4, 2),
            issuer: substr($value, $issuerType === 'cnpj' ? 6 : 9, $issuerType === 'cnpj' ? 14 : 11),
            issuerType: $issuerType,
            model: $model,
            modelName: $modelName,
            modelType: $modelType,
            series: substr($value, 22, 3),
            number: substr($value, 25, 9),
            emissionType: $value[34],
            site: $codeSize < 8 ? $value[$codeSize === 7 ? 35 : 36] : null,
            issuerKind: $codeSize === 6 ? $value[35] : null,
            numericCode: substr($value, 43 - $codeSize, $codeSize),
            checkDigit: $value[43],
        );
    }

    protected function documentName(): string
    {
        return 'chave-nfe';
    }

    /**
     * The key keeps letters (alphanumeric CNPJ), so it cannot strip to digits only: removes
     * the separators (ASCII whitespace, '.', '/' and '-') and uppercases ASCII letters. Any
     * other character is kept so that validation reports it as invalid_format.
     */
    protected function sanitize(string $value): string
    {
        return preg_replace('/[\s.\-\/]/', '', strtoupper($value)) ?? '';
    }

    protected function doValidate(): ?ReasonCode
    {
        $value = $this->sanitize($this->raw);

        if (strlen($value) !== 44) {
            return ReasonCode::WrongLength;
        }
        // Positions 7 to 18 (the CNPJ body) may hold letters; every other position is a digit.
        // The value has 44 bytes, so a match of these 44 ASCII characters covers all of it.
        if (preg_match('/\d{6}[0-9A-Z]{12}\d{26}/', $value) !== 1) {
            return ReasonCode::InvalidFormat;
        }
        if (!array_key_exists(substr($value, 0, 2), self::UFS)) {
            return ReasonCode::UnknownUf;
        }
        // Two numeric strings compare as numbers: the month runs from 01 to 12.
        $month = substr($value, 4, 2);
        if ($month < '01' || $month > '12' || !array_key_exists(substr($value, 20, 2), self::MODELS)) {
            return ReasonCode::InvalidFormat;
        }
        if ((string) self::checkDigit(substr($value, 0, 43)) !== $value[43]) {
            return ReasonCode::BadCheckDigit;
        }

        return self::issuerType($value) === null ? ReasonCode::BadCheckDigit : null;
    }

    /** The state, the model ('nfe', 'cte' and so on) and whether the issuer's CNPJ has letters. */
    protected function extractMeta(string $normalized): DocumentMeta
    {
        return new DocumentMeta(
            uf: self::UFS[substr($normalized, 0, 2)],
            type: self::MODELS[substr($normalized, 20, 2)][1],
            isAlphanumeric: preg_match('/[A-Z]/', $normalized) === 1,
        );
    }

    /** Groups of 4 characters separated by spaces, as the DANFE prints the key. */
    protected function mask(string $stripped): string
    {
        return preg_match('/^[0-9A-Z]{44}$/', $stripped) === 1 ? implode(' ', str_split($stripped, 4)) : $stripped;
    }

    /**
     * Module 11 check digit over the first 43 characters, each valued at its ASCII code minus
     * 48 (digits are 0 to 9, letters A to Z 17 to 42): weights 2 to 9 from the rightmost
     * character, starting again at 2; 0 when the remainder is 0 or 1, else 11 minus it.
     */
    private static function checkDigit(string $chars): int
    {
        $sum = 0;
        for ($i = strlen($chars) - 1, $w = 2; $i >= 0; $i--, $w = $w === 9 ? 2 : $w + 1) {
            $sum += (ord($chars[$i]) - 48) * $w;
        }
        $rest = $sum % 11;

        return $rest < 2 ? 0 : 11 - $rest;
    }

    /**
     * 'cnpj' when positions 7 to 20 are a valid CNPJ, 'cpf' when they are 000 followed by a
     * valid CPF (the MOC fills a CPF with zeros on the left), else null.
     *
     * @return 'cnpj'|'cpf'|null
     */
    private static function issuerType(string $value): ?string
    {
        $issuer = substr($value, 6, 14);
        if (Cnpj::isValidValue($issuer)) {
            return 'cnpj';
        }

        return str_starts_with($issuer, '000') && Cpf::isValidValue(substr($issuer, 3)) ? 'cpf' : null;
    }
}
