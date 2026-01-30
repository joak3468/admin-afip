{{-- resources/views/pdf/invoice_afip_c_original.blade.php --}}
@php
  $fmt = fn($n) => number_format((float)$n, 2, ',', '.');
  $qty = fn($n) => number_format((float)$n, 2, ',', '.');
  $pos = str_pad($invoice->afip_pos ?? 0, 5, '0', STR_PAD_LEFT);
  $num = str_pad($invoice->number ?? 0, 8, '0', STR_PAD_LEFT);
  $pv_y_num = "{$pos} {$num}";
  $emision  = optional($invoice->issued_at)->format('d/m/Y');
@endphp
<!doctype html>
<html>
<head>
  <meta charset="utf-8">
  <style>
    @page { margin: 18mm 15mm; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 12px; color:#111; }
    .row { display:flex; justify-content:space-between; gap:12px; }
    .box { border:1px solid #cfcfcf; border-radius:4px; padding:8px 10px; }
    .muted { color:#666; }
    .factura { font-size:22px; font-weight:700; letter-spacing:0.5px; }
    .cod { font-size:12px; }
    h1,h2,h3,p { margin:0; }
    table { width:100%; border-collapse:collapse; margin-top:8px; }
    th,td { padding:6px 8px; border-bottom:1px solid #e6e6e6; }
    th { background:#f7f7f7; text-align:left; }
    .right { text-align:right; }
    .totals td { border:none; }
    .footer { margin-top:12mm; font-size:10px; color:#444; }
  </style>
</head>
<body>

  <div class="row">
    <div>
      <div class="factura">FACTURA C <span class="cod">· COD. 011</span></div>
      <div class="muted">Punto de Venta: Comp. Nro: {{ $pv_y_num }}</div>
      <div class="muted">Fecha de Emisión: {{ $emision }}</div>
    </div>
    <div class="box">
      <strong>{{ config('app.company_name', 'FumigacionesNorte') }}</strong><br>
      {{ $invoice->location->address_text ?? '—' }}<br>
      CUIT: {{ config('einvoice.cuit', '—') }}<br>
      Ingresos Brutos: {{ config('einvoice.iibb', '—') }}<br>
      Inicio de actividades: {{ config('einvoice.start_date', '—') }}<br>
      Condición frente al IVA: Responsable Monotributo
    </div>
  </div>

  <div class="box" style="margin-top:8px">
    <strong>Apellido y Nombre / Razón Social:</strong> {{ $invoice->client->name }}<br>
    <strong>Domicilio:</strong> {{ $invoice->location->address_text ?? ($invoice->client->address ?? '—') }}<br>
    <strong>Condición frente al IVA:</strong> Consumidor Final
  </div>

  <table>
    <thead>
      <tr>
        <th style="width:55%">Código / Descripción</th>
        <th class="right" style="width:10%">Cantidad</th>
        <th style="width:10%">U. Medida</th>
        <th class="right" style="width:12%">Precio Unit.</th>
        <th class="right" style="width:13%">Subtotal</th>
      </tr>
    </thead>
    <tbody>
      @forelse($invoice->items as $it)
        <tr>
          <td>{{ $it->code ? $it->code.' · ' : '' }}{{ $it->description }}</td>
          <td class="right">{{ $qty($it->quantity ?? 1) }}</td>
          <td>{{ $it->unit ?? 'unidades' }}</td>
          <td class="right">{{ $fmt($it->unit_price ?? 0) }}</td>
          <td class="right">{{ $fmt(($it->quantity ?? 1) * ($it->unit_price ?? 0)) }}</td>
        </tr>
      @empty
        <tr>
          <td colspan="5">Servicio de fumigación y desratización</td>
        </tr>
      @endforelse
    </tbody>
  </table>

  <table class="totals" style="margin-top:6px">
    <tr>
      <td class="right" style="width:80%"><strong>Subtotal: $</strong></td>
      <td class="right" style="width:20%">{{ $fmt($invoice->total_amount) }}</td>
    </tr>
    <tr>
      <td class="right"><strong>Importe Otros Tributos: $</strong></td>
      <td class="right">0,00</td>
    </tr>
    <tr>
      <td class="right"><strong>Importe Total: $</strong></td>
      <td class="right"><strong>{{ $fmt($invoice->total_amount) }}</strong></td>
    </tr>
  </table>

  <div class="footer">
    <div><strong>CAE N°:</strong> {{ $invoice->afip_cae ?? '—' }} &nbsp;&nbsp;
         <strong>Fecha de Vto. de CAE:</strong> {{ optional($invoice->afip_cae_due_at)->format('d/m/Y') }}</div>
    <div>Comprobante Autorizado — Esta Agencia no se responsabiliza por los datos ingresados en el detalle de la operación.</div>
  </div>

</body>
</html>
