<?php

/*
 * Prestador do serviço nos documentos legais do site (Termos de uso, Política de privacidade e Acordo de tratamento de
 * dados) e no rodapé dos e-mails (App\Support\LegalInfo, também entregue ao site por /api/public/site). Sem razão social
 * ou CNPJ, valem os do certificado do selo ICP-Brasil ativo. O encarregado (DPO) precisa ter nome e e-mail divulgados
 * (LGPD art. 41 e Res. CD/ANPD 18/2024); sem eles, o site aponta para o Fale conosco com o assunto "Privacidade e
 * proteção de dados".
 */
return [
    'company' => env('LEGAL_COMPANY', ''),
    'cnpj' => env('LEGAL_CNPJ', ''),
    'address' => env('LEGAL_ADDRESS', ''),
    'dpo_name' => env('LEGAL_DPO_NAME', ''),
    'dpo_email' => env('LEGAL_DPO_EMAIL', ''),
];
