<?php

return [
  'mode' => env('EINVOICE_MODE', 'fake'),
  'default_pos' => (int) env('EINVOICE_DEFAULT_POS', 1),
  'default_voucher' => env('EINVOICE_DEFAULT_VOUCHER', 'FC'),
  'default_concept' => (int) env('EINVOICE_DEFAULT_CONCEPT', 2),
  'default_vat_aliquot' => (float) env('EINVOICE_DEFAULT_VAT', 21),

  'cuit'      => env('EINV_CUIT', '11111111111'),
  'iibb'      => env('EINV_IIBB', '11-11111111-1'),
  'start_date'=> env('EINV_START_DATE', '01/07/2015'),

  'cert_path' => env('EINVOICE_CERT_PATH'),
  'key_path'  => env('EINVOICE_KEY_PATH'),
  'key_pass'  => env('EINVOICE_KEY_PASS'),
  'access_token' => env('EINVOICE_ACCESS_TOKEN'),
  'default_notes' => env('EINV_DEFAULT_NOTES', 'Servicio de control de plagas correspondiente al período facturado.'),


  'voucher_map' => ['FA'=>1,'FB'=>6,'FC'=>11,'NCC' => 13,],
  'doc_type_map'=> ['RI'=>80,'CF'=>99],
];
