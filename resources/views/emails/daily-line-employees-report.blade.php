@php
    $lineCount = $lines->count();
    $countLabel = $lineCount === 1 ? '1 línea con tareas ejecutadas' : $lineCount.' líneas con tareas ejecutadas';

    $preheader = $countLabel.' · '.$date;

    $ink = '#12211A';
    $muted = '#6E7B74';
    $border = '#E4E9E4';
    $paper = '#EEF1EC';
    $accent = '#2F6F4E';
    $accentSoft = '#EAF2ED';

    $sans = '-apple-system, BlinkMacSystemFont, "Segoe UI", Helvetica, Arial, sans-serif';
    $mono = '"SFMono-Regular", Consolas, "Liberation Mono", Menlo, monospace';

    $headStyle = 'padding:10px 8px 6px 0; font-family:'.$sans.'; font-size:11px; font-weight:700; letter-spacing:0.08em; text-transform:uppercase; color:'.$muted.';';
    $cellStyle = 'padding:8px 8px 8px 0; border-top:1px solid '.$border.'; font-size:13px; line-height:1.4; color:'.$ink.';';
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="x-apple-disable-message-reformatting">
    <title>Personal por línea · {{ $date }}</title>
    <style>
        @media only screen and (max-width: 480px) {
            .lx-shell { padding: 16px 12px !important; }
            .lx-pad { padding-left: 22px !important; padding-right: 22px !important; }
            .lx-date { font-size: 20px !important; }
        }
    </style>
</head>
<body style="margin:0; padding:0; width:100%; background-color:{{ $paper }};">
    <div style="display:none; max-height:0; overflow:hidden; opacity:0; color:transparent;">{{ $preheader }}</div>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:{{ $paper }};">
        <tr>
            <td class="lx-shell" align="center" style="padding:32px 16px;">
                <table role="presentation" width="560" cellpadding="0" cellspacing="0" border="0" style="width:100%; max-width:560px; background-color:#FFFFFF; border:1px solid {{ $border }}; border-radius:4px;">

                    {{-- Encabezado: logo --}}
                    <tr>
                        <td class="lx-pad" style="padding:22px 32px; border-bottom:1px solid {{ $border }};">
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
                                        Resumen diario
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    {{-- Fecha de operación reportada --}}
                    <tr>
                        <td class="lx-pad" style="padding:32px 32px 8px 32px;">
                            <div style="font-family:{{ $sans }}; font-size:11px; font-weight:700; letter-spacing:0.14em; text-transform:uppercase; color:{{ $ink }};">Personal por línea</div>
                            <div style="margin-top:12px;">
                                <span class="lx-date" style="display:inline-block; padding:8px 14px; background-color:{{ $accentSoft }}; color:{{ $accent }}; font-family:{{ $mono }}; font-size:24px; font-weight:700; letter-spacing:-0.01em; border-radius:4px;">{{ $date }}</span>
                            </div>
                            <div style="margin-top:12px; font-family:{{ $mono }}; font-size:13px; color:{{ $muted }};">{{ $countLabel }}</div>
                        </td>
                    </tr>

                    {{-- Empleados de cada línea --}}
                    @foreach ($lines as $row)
                        @php
                            $employeeCount = $row['employees']->count();
                        @endphp
                        <tr>
                            <td class="lx-pad" style="padding:20px 32px {{ $loop->last ? '30px' : '4px' }} 32px;">
                                <div style="padding:2px 0 2px 12px; border-left:2px solid {{ $accent }};">
                                    <div style="font-family:{{ $sans }}; font-size:15px; font-weight:600; line-height:1.3; color:{{ $ink }};">{{ $row['line']->name }}</div>
                                    <div style="margin-top:5px; font-family:{{ $mono }}; font-size:12px; color:{{ $muted }};">{{ $row['line']->code }} · {{ $employeeCount === 1 ? '1 empleado' : $employeeCount.' empleados' }}</div>
                                </div>

                                @if ($employeeCount === 0)
                                    <div style="margin-top:10px; font-family:{{ $sans }}; font-size:13px; color:{{ $muted }};">Sin personal registrado</div>
                                @else
                                    <table width="100%" cellpadding="0" cellspacing="0" border="0" style="margin-top:6px;">
                                        <tr>
                                            <th align="left" width="22%" style="{{ $headStyle }}">Código</th>
                                            <th align="left" style="{{ $headStyle }}">Nombre</th>
                                            <th align="left" width="28%" style="{{ $headStyle }}">Posición</th>
                                        </tr>
                                        @foreach ($row['employees'] as $employee)
                                            <tr>
                                                <td valign="top" style="{{ $cellStyle }} font-family:{{ $mono }};">{{ $employee['code'] }}</td>
                                                <td valign="top" style="{{ $cellStyle }} font-family:{{ $sans }};">{{ $employee['name'] }}</td>
                                                <td valign="top" style="{{ $cellStyle }} font-family:{{ $mono }};">{{ implode(', ', $employee['positions']) ?: '—' }}</td>
                                            </tr>
                                        @endforeach
                                    </table>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </table>

                <div style="max-width:560px; margin-top:16px; font-family:{{ $sans }}; font-size:11px; line-height:1.5; color:{{ $muted }};">
                    Notificación automática de {{ config('app.name') }}. No respondas a este correo.
                </div>
            </td>
        </tr>
    </table>
</body>
</html>
