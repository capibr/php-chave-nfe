<?php

declare(strict_types=1);

namespace Capibr\ChaveNfe;

/**
 * Everything the 44 characters of a valid access key say, as {@see ChaveNfe::parse()}
 * returns it.
 *
 * The fields mirror the TypeScript `ChaveNfeInfo` interface; {@see toArray()} gives the same
 * keys and values as the TypeScript object.
 *
 * @api
 */
final readonly class ChaveNfeInfo
{
    public function __construct(
        /** The state of the issuer, e.g. 'SP' (from cUF, positions 1 and 2). */
        public string $uf,
        /** The IBGE code of the state, e.g. '35' (cUF). */
        public string $ufCode,
        /** Year of issue, 2000 plus the two digits of AAMM (positions 3 and 4). */
        public int $year,
        /** Month of issue, 1 to 12 (positions 5 and 6). */
        public int $month,
        /** The issuer: a 14-character CNPJ, or an 11-digit CPF (positions 7 to 20). */
        public string $issuer,
        /** 'cnpj' or 'cpf'. */
        public string $issuerType,
        /** The model code, e.g. '55' (mod, positions 21 and 22). */
        public string $model,
        /** The model name, e.g. 'NF-e'. */
        public string $modelName,
        /** The model as a short identifier, e.g. 'nfe' (also meta->type). */
        public string $modelType,
        /** The series, 3 digits (serie, positions 23 to 25). */
        public string $series,
        /** The document number, 9 digits (positions 26 to 34). */
        public string $number,
        /** The form of issue (tpEmis, position 35). */
        public string $emissionType,
        /** The authorizer site (nSiteAutoriz) of NFCom, NF3e, NFAg, NFGas and DC-e, else null. */
        public ?string $site,
        /** The kind of issuer (tpEmit) of the DC-e, else null. */
        public ?string $issuerKind,
        /** The numeric code (cNF and its equivalents): 8 digits, or 7 or 6 in some models. */
        public string $numericCode,
        /** The check digit (cDV, position 44). */
        public string $checkDigit,
    ) {
    }

    /**
     * The fields as an array with the TypeScript property names.
     *
     * @return array{
     *     uf: string,
     *     ufCode: string,
     *     year: int,
     *     month: int,
     *     issuer: string,
     *     issuerType: string,
     *     model: string,
     *     modelName: string,
     *     modelType: string,
     *     series: string,
     *     number: string,
     *     emissionType: string,
     *     site: ?string,
     *     issuerKind: ?string,
     *     numericCode: string,
     *     checkDigit: string,
     * }
     */
    public function toArray(): array
    {
        return [
            'uf' => $this->uf,
            'ufCode' => $this->ufCode,
            'year' => $this->year,
            'month' => $this->month,
            'issuer' => $this->issuer,
            'issuerType' => $this->issuerType,
            'model' => $this->model,
            'modelName' => $this->modelName,
            'modelType' => $this->modelType,
            'series' => $this->series,
            'number' => $this->number,
            'emissionType' => $this->emissionType,
            'site' => $this->site,
            'issuerKind' => $this->issuerKind,
            'numericCode' => $this->numericCode,
            'checkDigit' => $this->checkDigit,
        ];
    }
}
