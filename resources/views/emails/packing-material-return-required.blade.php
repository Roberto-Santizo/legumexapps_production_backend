@php
    $eyebrow = 'Devolución de material de empaque';
    $headline = $productName ?: 'Tarea de plan semanal';
    $preheader = trim(($weeklyPlan ? $weeklyPlan.' · ' : '').$headline.' · faltan '.number_format($missingBoxes, 2).' cajas');
    $fmt = fn ($value) => number_format((float) $value, 2);

    $ink = '#12211A';
    $muted = '#6E7B74';
    $line = '#E4E9E4';
    $paper = '#EEF1EC';
    $accent = '#2F6F4E';
    $accentSoft = '#EAF2ED';

    $sans = '-apple-system, BlinkMacSystemFont, "Segoe UI", Helvetica, Arial, sans-serif';
    $mono = '"SFMono-Regular", Consolas, "Liberation Mono", Menlo, monospace';
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="x-apple-disable-message-reformatting">
    <title>{{ $eyebrow }} · Tarea #{{ $taskId }}</title>
    <style>
        @media only screen and (max-width: 480px) {
            .lx-shell { padding: 16px 12px !important; }
            .lx-pad { padding-left: 22px !important; padding-right: 22px !important; }
            .lx-headline { font-size: 21px !important; }
        }
    </style>
</head>
<body style="margin:0; padding:0; width:100%; background-color:{{ $paper }};">
    <div style="display:none; max-height:0; overflow:hidden; opacity:0; color:transparent;">{{ $preheader }}</div>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:{{ $paper }};">
        <tr>
            <td class="lx-shell" align="center" style="padding:32px 16px;">
                <table role="presentation" width="560" cellpadding="0" cellspacing="0" border="0" style="width:100%; max-width:560px; background-color:#FFFFFF; border:1px solid {{ $line }}; border-radius:4px;">

                    {{-- Encabezado: logo y plan semanal --}}
                    <tr>
                        <td class="lx-pad" style="padding:22px 32px; border-bottom:1px solid {{ $line }};">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                                <tr>
                                    <td align="left" valign="middle">
                                        @if (! empty($logoUrl))
                                            <img src="{{ $logoUrl }}" alt="{{ config('app.name') }}" height="28" style="display:block; height:28px; width:auto; border:0;">
                                        @else
                                            <span style="font-family:{{ $sans }}; font-size:15px; font-weight:700; letter-spacing:-0.01em; color:{{ $ink }};">{{ config('app.name') }}</span>
                                        @endif
                                    </td>
                                    <td align="right" valign="middle" style="font-family:{{ $mono }}; font-size:11px; letter-spacing:0.06em; text-transform:uppercase; color:{{ $muted }};">
                                        {{ $weeklyPlan ?: 'Plan semanal' }}
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    {{-- Producto, línea y fecha de operación --}}
                    <tr>
                        <td class="lx-pad" style="padding:32px 32px 24px 32px;">
                            <div style="font-family:{{ $sans }}; font-size:11px; font-weight:700; letter-spacing:0.14em; text-transform:uppercase; color:{{ $ink }};">{{ $eyebrow }}</div>
                            <h1 class="lx-headline" style="margin:10px 0 0 0; font-family:{{ $sans }}; font-size:25px; line-height:1.2; font-weight:700; letter-spacing:-0.02em; color:{{ $ink }};">{{ $headline }}</h1>
                            <div style="margin-top:8px; font-family:{{ $mono }}; font-size:13px; color:{{ $muted }};">
                                {{ $lineName ? $lineName.' · ' : '' }}Tarea #{{ $taskId }}{{ $operationDate ? ' · '.$operationDate->format('d/m/Y') : '' }}
                            </div>
                        </td>
                    </tr>

                    {{-- Cajas --}}
                    <tr>
                        <td class="lx-pad" style="padding:0 32px 24px 32px;">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-top:1px solid {{ $line }}; border-bottom:1px solid {{ $line }};">
                                <tr>
                                    @foreach ([['Planificadas', $plannedBoxes, false], ['Producidas', $producedBoxes, false], ['Faltantes', $missingBoxes, true]] as [$label, $value, $highlight])
                                        <td width="33%" valign="top" style="padding:16px 0;">
                                            <div style="font-family:{{ $sans }}; font-size:11px; font-weight:700; letter-spacing:0.1em; text-transform:uppercase; color:{{ $muted }};">Cajas {{ $label }}</div>
                                            <div style="margin-top:7px; font-family:{{ $mono }}; font-size:17px; font-weight:700; color:{{ $highlight ? $accent : $ink }};">
                                                @if ($highlight)
                                                    <span style="display:inline-block; padding:3px 9px; background-color:{{ $accentSoft }}; border-radius:3px;">{{ $fmt($value) }}</span>
                                                @else
                                                    {{ $fmt($value) }}
                                                @endif
                                            </div>
                                        </td>
                                    @endforeach
                                </tr>
                            </table>
                        </td>
                    </tr>

                    {{-- Materiales a devolver --}}
                    <tr>
                        <td class="lx-pad" style="padding:0 32px 30px 32px;">
                            <div style="font-family:{{ $sans }}; font-size:11px; font-weight:700; letter-spacing:0.14em; text-transform:uppercase; color:{{ $muted }}; padding-bottom:6px; border-bottom:1px solid {{ $line }};">
                                Materiales a devolver
                            </div>

                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                                <tr>
                                    <td style="padding:10px 8px 6px 0; font-family:{{ $sans }}; font-size:11px; font-weight:700; letter-spacing:0.08em; text-transform:uppercase; color:{{ $muted }};">Material</td>
                                    <td align="right" style="padding:10px 8px 6px 0; font-family:{{ $sans }}; font-size:11px; font-weight:700; letter-spacing:0.08em; text-transform:uppercase; color:{{ $muted }};">Entregado</td>
                                    <td align="right" style="padding:10px 0 6px 0; font-family:{{ $sans }}; font-size:11px; font-weight:700; letter-spacing:0.08em; text-transform:uppercase; color:{{ $muted }};">A devolver</td>
                                </tr>
                                @foreach ($materials as $material)
                                    <tr>
                                        <td style="padding:12px 8px 12px 0; border-top:1px solid {{ $line }};">
                                            <div style="font-family:{{ $mono }}; font-size:12px; color:{{ $muted }};">{{ $material['code'] ?? '—' }}</div>
                                            <div style="margin-top:3px; font-family:{{ $sans }}; font-size:14px; line-height:1.35; color:{{ $ink }};">{{ $material['name'] ?? '—' }}</div>
                                        </td>
                                        <td align="right" valign="top" style="padding:12px 8px 12px 0; border-top:1px solid {{ $line }}; font-family:{{ $mono }}; font-size:14px; color:{{ $ink }}; white-space:nowrap;">{{ $fmt($material['delivered']) }}</td>
                                        <td align="right" valign="top" style="padding:12px 0; border-top:1px solid {{ $line }}; font-family:{{ $mono }}; font-size:14px; font-weight:700; color:{{ $accent }}; white-space:nowrap;">{{ $fmt($material['to_return']) }}</td>
                                    </tr>
                                @endforeach
                            </table>
                        </td>
                    </tr>
                </table>

                <div style="max-width:560px; margin-top:16px; font-family:{{ $sans }}; font-size:11px; line-height:1.5; color:{{ $muted }};">
                    Notificación automática de {{ config('app.name') }}. No respondas a este correo.
                </div>
            </td>
        </tr>
    </table>
</body>
</html>
