<?php

declare(strict_types=1);

namespace Capibr\ChaveNfe;

/**
 * Tudo o que os 44 caracteres de uma chave de acesso válida dizem, como
 * {@see ChaveNfe::parse()} devolve.
 *
 * Os campos espelham a interface `ChaveNfeInfo` do TypeScript; {@see toArray()} dá as
 * mesmas chaves e valores do objeto TypeScript.
 *
 * @api
 */
final readonly class ChaveNfeInfo
{
    public function __construct(
        /** A UF do emitente, por exemplo 'SP' (do cUF, posições 1 e 2). */
        public string $uf,
        /** O código IBGE da UF, por exemplo '35' (cUF). */
        public string $ufCode,
        /** Ano de emissão, 2000 mais os dois dígitos do AAMM (posições 3 e 4). */
        public int $year,
        /** Mês de emissão, de 1 a 12 (posições 5 e 6). */
        public int $month,
        /** O emitente: um CNPJ de 14 caracteres ou um CPF de 11 dígitos (posições 7 a 20). */
        public string $issuer,
        /** 'cnpj' ou 'cpf'. */
        public string $issuerType,
        /** O código do modelo, por exemplo '55' (mod, posições 21 e 22). */
        public string $model,
        /** O nome do modelo, por exemplo 'NF-e'. */
        public string $modelName,
        /** O modelo como identificador curto, por exemplo 'nfe' (também meta->type). */
        public string $modelType,
        /** A série, 3 dígitos (serie, posições 23 a 25). */
        public string $series,
        /** O número do documento, 9 dígitos (posições 26 a 34). */
        public string $number,
        /** A forma de emissão (tpEmis, posição 35). */
        public string $emissionType,
        /** O site autorizador (nSiteAutoriz) de NFCom, NF3e, NFAg, NFGas e DC-e; senão, null. */
        public ?string $site,
        /** O tipo de emitente (tpEmit) da DC-e; senão, null. */
        public ?string $issuerKind,
        /** O código numérico (cNF e seus equivalentes): 8 dígitos, ou 7 ou 6 em alguns modelos. */
        public string $numericCode,
        /** O dígito verificador (cDV, posição 44). */
        public string $checkDigit,
    ) {
    }

    /**
     * Os campos como array, com os nomes de propriedade do TypeScript.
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
