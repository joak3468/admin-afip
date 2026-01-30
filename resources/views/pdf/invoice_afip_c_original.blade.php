@php
  $fmt = fn($n) => number_format((float)$n, 2, ',', '.');
  $qty = fn($n) => number_format((float)$n, 2, ',', '.');

  $pos5 = str_pad((int)($invoice->afip_pos ?? 0), 5, '0', STR_PAD_LEFT);   // para "Punto de Venta"

  $comp = "$invoice->number";
  $emision = optional($invoice->issued_at)->format('d/m/Y');

  $period_from = optional($invoice->period_from ?? null)->format('d/m/Y');
  $period_to   = optional($invoice->period_to   ?? null)->format('d/m/Y');
  $due_date    = optional($invoice->due_at      ?? null)->format('d/m/Y');

  $cuit   = config('einvoice.cuit') ?: '—';
  $iibb   = config('einvoice.iibb') ?: '—';
  $start  = config('einvoice.start_date') ?: '—';
  $emisor = config('app.company_name', 'FumigacionesNorte');
  $domEmi = config('app.datos.domicilio_comercial', 'ERROR');
  $razon_social = config('app.datos.razon_social', 'ERROR');
  $cdiva = config('app.datos.cdiva', 'ERROR');
  $domRec = $invoice->client->address ?? ($invoice->location->address_text ?? '—');
  
  
  
  

@endphp
<!doctype html>
<html>
<head>
<meta charset="utf-8">

<style>
  @page { margin: 12mm; }
  body { font-family: DejaVu Sans, sans-serif; font-size: 12px; color:#000; line-height: 1.25; }
  .center { text-align:center; }
  .muted { color:#444; }
  .mb6{margin-bottom:6px;} .mb8{margin-bottom:8px;} .mb12{margin-bottom:12px;}

  table.hdr { width:100%; border-collapse: collapse; }
  table.hdr td { border:1px solid #000; vertical-align: top; padding:6px 8px; }
  .hdr-left{ width:50%; }
  .hdr-right{ width:50%; }
  .factura { font-weight:700; font-size:22px; }
  .Cbox { font-size:28px; font-weight:700; width:18mm; margin:4px auto 4px; }
  .cod { font-size:12px; }

  .hdr-wrap{ position:relative; }
  .hdr-mid-overlay{
    position:absolute;
    top:4%;
    left:50%;
    transform:translate(-50%,-50%);
    border:1px solid #000;
    text-align:center;
    background:#fff;
    z-index:2;
  }

  .box { border:1px solid #000; padding:6px 8px; }
  .titlebar { border:1px solid #000; padding:4px 8px; font-weight:700; background:#fff; }

  table.border { width:100%; border-collapse: collapse; }
  table.border th, table.border td { border:1px solid #000; padding:6px; }
  table.border thead th { background:#f2f2f2; }
  .right { text-align:right; }
  .nowrap { white-space:nowrap; }
  .wrap { word-break:break-word; }

  table.totals { width:100%; border-collapse: collapse; margin-top:10px; }
  table.totals td { padding:4px 6px; border:none; }

  table.foot { width:100%; border-collapse: collapse; margin-top:10mm; }
  table.foot td { vertical-align: top; border:none; }

  table.border-outer { width:100%; border-collapse: separate; border-spacing:0; border:1px solid #000; }
  table.border-outer th, table.border-outer td { border:none; padding:6px; }
</style>

</head>
<body>
  <div class="sheet">

    <div class="titlebar center"><h1>ORIGINAL</h1></div>

<div class="hdr-wrap mb8">
  <table class="hdr hdr-two">
    <tr>
      <td class="hdr-left">
        <div class="factura center"><h6>{{ $razon_social }}</h6></div>
        <div class="muted"><strong>Razón Social:</strong> {{ $razon_social }}</div>
        <div class="muted"><strong>Domicilio Comercial:</strong> {{ $domEmi }}</div>
        <div class="muted"><strong>Condición frente al IVA: {{ $cdiva }}</strong></div>
      </td>

      <td class="hdr-right" style="padding-left: 50px;">
        <div class="factura">FACTURA</div>
        <div class="muted">Punto de Venta: <strong>{{ $pos5 }}</strong> &nbsp;&nbsp; Comp. Nro: <strong>{{ $comp }}</strong></div>
        <div class="muted">Fecha de Emisión: <strong>{{ $emision }}</strong></div>
        <br>
        <div class="muted">CUIT: <strong>{{ $cuit }}</strong></div>
        <div class="muted">Ingresos Brutos: <strong>{{ $iibb }}</strong></div>
        <div class="muted">Fecha de Inicio de Actividades: <strong>{{ $start }}</strong></div>
      </td>
    </tr>
  </table>
  <div class="hdr-mid-overlay">
    <div class="Cbox">C</div>
    <div class="cod"><b>COD. 011</b></div>
  </div>
</div>

    <table class="border mb8">
      <tr>
        <td><strong>Período Facturado Desde:</strong> {{ $period_from ?: '—' }}</td>
        <td><strong>Hasta:</strong> {{ $period_to ?: '—' }}</td>
        <td><strong>Fecha de Vto. para el pago:</strong> {{ $due_date ?: '—' }}</td>
      </tr>
    </table>

    <table class="border-outer mb8">
      <tr>
        <td style="width:50%"><strong>DOC.:</strong> {{ ($invoice->location && $invoice->location->billingData && $invoice->location->billingData->cuit) ? $invoice->location->billingData->cuit : ($invoice->client->cuit ?? '-') }}</td>
        <td style="width:50%"><strong>Apellido y Nombre / Razón Social :</strong> {{ ($invoice->location && $invoice->location->billingData && $invoice->location->billingData->razon_social) ? $invoice->location->billingData->razon_social : ($invoice->client->razon_social ?? '') }}</td>
      </tr>
      <tr>
        <td style="width:50%"><strong>Condición frente al IVA:</strong>  {{ (($invoice->location && $invoice->location->billingData && $invoice->location->billingData->iva_condition) ? $invoice->location->billingData->iva_condition : ($invoice->client->iva_condition ?? 'CF')) == 'CF' ? 'Consumidor Final' : 'IVA Responsable Inscripto' }}</td>
        <td style="width:50%"><strong>Domicilio:</strong> {{ $invoice->location->address_text }}</td>
      </tr>
      <tr>
        <td><strong>Condición de venta:</strong> Contado / Transferencia Bancaria</td>
      </tr>
    </table>



    <table class="border">
      <thead>
        <tr>
          <th style="width:8%">Código</th>
          <th>Producto / Servicio</th>
          <th style="width:10%" class="right">Cantidad</th>
          <th style="width:10%">U. Medida</th>
          <th style="width:12%" class="right">Precio Unit.</th>
          <th style="width:10%" class="right">% Bonif</th>
          <th style="width:12%" class="right">Imp. Bonif.</th>
          <th style="width:12%" class="right">Subtotal</th>
        </tr>
      </thead>
      <tbody>
        @forelse($invoice->items as $it)
          @php
            $q = (float)($it->quantity ?? 1);
            $pu = (float)($it->unit_price ?? 0);
            $sub = $q * $pu;
          @endphp
          <tr>
            <td class="nowrap">{{ $it->code ?? '' }}</td>
            <td class="wrap">{{ $it->description }}</td>
            <td class="right">{{ $qty($q) }}</td>
            <td>{{ $it->unit ?? 'unidades' }}</td>
            <td class="right">{{ $fmt($pu) }}</td>
            <td class="right">0,00</td>
            <td class="right">0,00</td>
            <td class="right">{{ $fmt($sub) }}</td>
          </tr>
        @empty
          <tr>
            <td></td>
            <td>Servicio de fumigación y desratización</td>
            <td class="right">1,00</td>
            <td>unidades</td>
            <td class="right">{{ $fmt($invoice->total_amount) }}</td>
            <td class="right">0,00</td>
            <td class="right">0,00</td>
            <td class="right">{{ $fmt($invoice->total_amount) }}</td>
          </tr>
        @endforelse
      </tbody>
    </table>

    <table class="totals">
      <tr>
        <td style="width:60%"></td>
        <td style="width:20%" class="right"><strong>Subtotal: $</strong></td>
        <td style="width:20%" class="right">{{ $fmt($invoice->total_amount) }}</td>
      </tr>
      <tr>
        <td></td>
        <td class="right"><strong>Importe Otros Tributos: $</strong></td>
        <td class="right">0,00</td>
      </tr>
      <tr>
        <td></td>
        <td class="right"><strong>Importe Total: $</strong></td>
        <td class="right"><strong>{{ $fmt($invoice->total_amount) }}</strong></td>
      </tr>
    </table>

    <table class="foot">
      <tr>
        <td style="width:55%">
          @if(!empty($qr_data_uri))
            <img src="{{ $qr_data_uri }}" alt="AFIP QR" style="width:32mm;height:32mm;">
          @elseif(!empty($qr_url))
            <img src="{{ $qr_url }}" alt="AFIP QR" style="width:32mm;height:32mm;">
          @else
            <div>AFIP QR</div>
          @endif
          <div style="margin-top:6px">
            <strong>Comprobante Autorizado</strong><br>
            <span class="muted">Esta Agencia no se responsabiliza por los datos ingresados en el detalle de la operación.</span>
          </div>
        </td>
        <td class="right" style="width:45%">
          <div><strong>Pág.:</strong> 1/1 &nbsp;&nbsp; <strong>CAE N°:</strong> {{ $invoice->afip_cae ?? '—' }}</div>
          <div><strong>Fecha de Vto. de CAE:</strong> {{ optional($invoice->afip_cae_due_at)->format('d/m/Y') }}</div>
        </td>
      </tr>
    </table>

  </div>
</body>
</html>
