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
 * Valida, formata, decodifica e gera a chave de acesso de 44 caracteres da NF-e, NFC-e,
 * CT-e, CT-e OS, MDF-e, BP-e, GTV-e, NF3e, NFCom, NFAg, NFGas e DC-e.
 *
 * Verifica o tamanho, os caracteres (letras só nas 12 primeiras posições do CNPJ do
 * emitente, como o CNPJ alfanumérico permite), a UF, o mês, o modelo, o dígito
 * verificador (módulo 11) e o CNPJ (pelo capibr/cnpj) ou o CPF (pelo capibr/cpf) do emitente.
 *
 * Use como objeto (`(new ChaveNfe($value))->validate()`, com listas de permissão e de bloqueio)
 * ou pelos atalhos estáticos, que espelham os auxiliares do TypeScript:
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
    /** Códigos IBGE das 27 unidades federativas. */
    private const UFS = [
        '11' => 'RO', '12' => 'AC', '13' => 'AM', '14' => 'RR', '15' => 'PA', '16' => 'AP', '17' => 'TO',
        '21' => 'MA', '22' => 'PI', '23' => 'CE', '24' => 'RN', '25' => 'PB', '26' => 'PE', '27' => 'AL',
        '28' => 'SE', '29' => 'BA', '31' => 'MG', '32' => 'ES', '33' => 'RJ', '35' => 'SP', '41' => 'PR',
        '42' => 'SC', '43' => 'RS', '50' => 'MS', '51' => 'MT', '52' => 'GO', '53' => 'DF',
    ];

    /**
     * Os modelos de documento cuja chave de acesso tem este layout, com nome, identificador
     * curto e tamanho do código numérico: 8 (cNF depois do tpEmis), 7 (nSiteAutoriz e depois
     * o código) ou 6 (DC-e: tpEmit, nSiteAutoriz e depois o código).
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

    /** Valida $value; meta traz a UF (uf), o modelo (type) e isAlphanumeric. */
    public static function validateValue(string $value): ValidationResult
    {
        return (new self($value))->validate();
    }

    /** True quando $value é uma chave de acesso válida (com ou sem separadores). */
    public static function isValidValue(string $value): bool
    {
        return (new self($value))->isValid();
    }

    /** Agrupa os 44 caracteres em blocos de 4; qualquer outro valor volta sem separadores. */
    public static function formatValue(string $value): string
    {
        return (new self($value))->format();
    }

    /** Remove os separadores (espaços em branco, '.', '/' e '-') e põe as letras em maiúsculas. */
    public static function stripValue(string $value): string
    {
        return (new self($value))->strip();
    }

    /** Os campos decodificados de uma chave válida (UF, data, emitente, modelo, série, número), ou null. */
    public static function parseValue(string $value): ?ChaveNfeInfo
    {
        return (new self($value))->parse();
    }

    /**
     * Gera uma chave de acesso válida.
     *
     * @param string $model O código do modelo ('55', NF-e, por padrão).
     * @param bool $formatted Quando true, devolve a chave em grupos de 4 caracteres.
     * @param bool $alphanumeric Quando true, o emitente é um CNPJ alfanumérico.
     *
     * @throws \InvalidArgumentException Quando $model não é um dos modelos conhecidos.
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

    /**
     * Os campos decodificados de uma chave válida, ou null. As listas de permissão e de
     * bloqueio não são consultadas.
     */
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
     * A chave mantém letras (CNPJ alfanumérico), então não dá para reduzi-la a dígitos: remove
     * os separadores (espaços em branco ASCII, '.', '/' e '-') e põe as letras ASCII em
     * maiúsculas. Qualquer outro caractere é mantido, para que a validação o aponte como
     * invalid_format.
     */
    protected function sanitize(string $value): string
    {
        return preg_replace('/[\t\n\x0B\f\r .\-\/]/', '', strtoupper($value)) ?? '';
    }

    protected function doValidate(): ?ReasonCode
    {
        $value = $this->sanitize($this->raw);

        if (strlen($value) !== 44) {
            return ReasonCode::WrongLength;
        }
        // As posições 7 a 18 (o corpo do CNPJ) podem ter letras; todas as outras são dígitos.
        // O valor tem 44 bytes, então um casamento destes 44 caracteres ASCII cobre o valor inteiro.
        if (preg_match('/\d{6}[0-9A-Z]{12}\d{26}/', $value) !== 1) {
            return ReasonCode::InvalidFormat;
        }
        if (!array_key_exists(substr($value, 0, 2), self::UFS)) {
            return ReasonCode::UnknownUf;
        }
        // Duas strings numéricas são comparadas como números: o mês vai de 01 a 12.
        $month = substr($value, 4, 2);
        if ($month < '01' || $month > '12' || !array_key_exists(substr($value, 20, 2), self::MODELS)) {
            return ReasonCode::InvalidFormat;
        }
        if ((string) self::checkDigit(substr($value, 0, 43)) !== $value[43]) {
            return ReasonCode::BadCheckDigit;
        }

        return self::issuerType($value) === null ? ReasonCode::BadCheckDigit : null;
    }

    /** A UF, o modelo ('nfe', 'cte' e assim por diante) e se o CNPJ do emitente tem letras. */
    protected function extractMeta(string $normalized): DocumentMeta
    {
        return new DocumentMeta(
            uf: self::UFS[substr($normalized, 0, 2)],
            type: self::MODELS[substr($normalized, 20, 2)][1],
            isAlphanumeric: preg_match('/[A-Z]/', $normalized) === 1,
        );
    }

    /** Grupos de 4 caracteres separados por espaços, como o DANFE imprime a chave. */
    protected function mask(string $stripped): string
    {
        return preg_match('/^[0-9A-Z]{44}$/', $stripped) === 1 ? implode(' ', str_split($stripped, 4)) : $stripped;
    }

    /**
     * Dígito verificador de módulo 11 sobre os 43 primeiros caracteres, cada um valendo seu
     * código ASCII menos 48 (dígitos valem 0 a 9, letras A a Z valem 17 a 42): pesos 2 a 9 a
     * partir do caractere mais à direita, recomeçando em 2; 0 quando o resto é 0 ou 1, senão
     * 11 menos o resto.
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
     * 'cnpj' quando as posições 7 a 20 são um CNPJ válido, 'cpf' quando são 000 seguido de um
     * CPF válido (o MOC completa o CPF com zeros à esquerda); senão, null.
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
