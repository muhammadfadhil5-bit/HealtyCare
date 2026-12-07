{!! '<'.'?xml version="1.0" encoding="UTF-8"?'.'>' !!}
{!! '<'.'?mso-application progid="Excel.Sheet"?'.'>' !!}
{{-- Excel 2003 XML (SpreadsheetML): dua sheet, dibuka langsung oleh Excel/LibreOffice. Isi mengikuti hak akses role. --}}
<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet" xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet">
{!! '<Styles><'.'Style ss:ID="h"><Font ss:Bold="1"/></'.'Style><'.'Style ss:ID="rp"><NumberFormat ss:Format="#,##0"/></'.'Style></Styles>' !!}
<Worksheet ss:Name="Ringkasan"><Table>
<Row><Cell ss:StyleID="h"><Data ss:Type="String">Dashboard Owner</Data></Cell></Row>
<Row><Cell><Data ss:Type="String">Periode</Data></Cell><Cell><Data ss:Type="String">{{ $from->format('d/m/Y') }} – {{ $to->format('d/m/Y') }}</Data></Cell></Row>
<Row><Cell><Data ss:Type="String">Outlet</Data></Cell><Cell><Data ss:Type="String">{{ $outletId ? $allOutlets->firstWhere('id', $outletId)?->name : 'Semua outlet' }}</Data></Cell></Row>
<Row><Cell><Data ss:Type="String">Dicetak</Data></Cell><Cell><Data ss:Type="String">{{ now()->format('d/m/Y H.i') }} oleh {{ $printedBy }}</Data></Cell></Row>
<Row/>
<Row><Cell ss:StyleID="h"><Data ss:Type="String">Angka</Data></Cell><Cell ss:StyleID="h"><Data ss:Type="String">Nilai</Data></Cell><Cell ss:StyleID="h"><Data ss:Type="String">Dibanding periode lalu</Data></Cell></Row>
@php
    $lines = [['Omzet (total tagihan)', $c['revenue']['value'], $c['revenue']['cmp']['text']]];
    if ($finance) {
        $lines[] = ['Laba (dari laporan keuangan)', $c['profit']['value'], $c['profit']['value'] === null ? 'Laba per outlet belum tersedia' : $c['profit']['cmp']['text']];
        $lines[] = ['Uang masuk', $c['collected']['value'], $c['collected']['cmp']['text']];
        $lines[] = ['Belum dibayar penjamin', $c['unpaid']['value'], ''];
    }
    $lines[] = ['Kunjungan (klinik)', $c['visits']['value'], $c['visits']['cmp']['text']];
    $lines[] = ['Pasien baru', $c['visits']['new'], ''];
    $lines[] = ['Pasien lama', $c['visits']['old'], ''];
    $lines[] = ['Rata-rata per kunjungan', round((float) $c['avg']['value']), $c['avg']['cmp']['text']];
    if ($finance && $fees) { $lines[] = ['Fee dokter', $fees['total'], $fees['pct'].'% dari omzet klinik']; }
@endphp
@foreach($lines as [$l, $v, $t])
<Row><Cell><Data ss:Type="String">{{ $l }}</Data></Cell>@if($v === null)<Cell><Data ss:Type="String">-</Data></Cell>@else<Cell ss:StyleID="rp"><Data ss:Type="Number">{{ (float) $v }}</Data></Cell>@endif<Cell><Data ss:Type="String">{{ $t }}</Data></Cell></Row>
@endforeach
</Table></Worksheet>
<Worksheet ss:Name="Per outlet"><Table>
<Row><Cell ss:StyleID="h"><Data ss:Type="String">Outlet</Data></Cell><Cell ss:StyleID="h"><Data ss:Type="String">Omzet</Data></Cell><Cell ss:StyleID="h"><Data ss:Type="String">Kunjungan / transaksi</Data></Cell><Cell ss:StyleID="h"><Data ss:Type="String">Dibanding periode lalu</Data></Cell><Cell ss:StyleID="h"><Data ss:Type="String">Data terakhir</Data></Cell></Row>
@foreach($rows as $r)
<Row><Cell><Data ss:Type="String">{{ $r['name'] }}</Data></Cell><Cell ss:StyleID="rp"><Data ss:Type="Number">{{ $r['revenue'] }}</Data></Cell><Cell><Data ss:Type="Number">{{ $r['count'] }}</Data></Cell><Cell><Data ss:Type="String">{{ $r['cmp']['text'] }}</Data></Cell><Cell><Data ss:Type="String">{{ $r['last']['text'] }}</Data></Cell></Row>
@endforeach
<Row><Cell ss:StyleID="h"><Data ss:Type="String">Total</Data></Cell><Cell ss:StyleID="rp"><Data ss:Type="Number">{{ collect($rows)->sum('revenue') }}</Data></Cell><Cell><Data ss:Type="Number">{{ collect($rows)->where('apotek', false)->sum('count') }}</Data></Cell></Row>
</Table></Worksheet>
</Workbook>
