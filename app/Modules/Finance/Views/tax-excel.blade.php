{!! "<"."?xml version=\"1.0\" encoding=\"UTF-8\"?".">" !!}
{!! "<"."?mso-application progid=\"Excel.Sheet\"?".">" !!}
<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet" xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet">
<Worksheet ss:Name="PPN apotek"><Table>
<Row><Cell><Data ss:Type="String">Bulan</Data></Cell><Cell><Data ss:Type="String">Penjualan apotek (DPP)</Data></Cell></Row>
@foreach($ppn as $m => $v)<Row><Cell><Data ss:Type="String">{{ $m }}</Data></Cell><Cell><Data ss:Type="Number">{{ $v }}</Data></Cell></Row>
@endforeach
</Table></Worksheet>
<Worksheet ss:Name="PPh 21"><Table>
<Row><Cell><Data ss:Type="String">Periode</Data></Cell><Cell><Data ss:Type="String">Pegawai</Data></Cell><Cell><Data ss:Type="String">Bruto</Data></Cell><Cell><Data ss:Type="String">PPh 21 (perkiraan)</Data></Cell></Row>
@foreach($pph21 as $p)<Row><Cell><Data ss:Type="String">{{ $p['period'] }}</Data></Cell><Cell><Data ss:Type="String">{{ $p['employee'] }}</Data></Cell><Cell><Data ss:Type="Number">{{ $p['gross'] }}</Data></Cell><Cell><Data ss:Type="Number">{{ $p['pph21'] }}</Data></Cell></Row>
@endforeach
</Table></Worksheet>
</Workbook>
