<?php
// Build Office Open XML fixtures from synthetic values.
function rpi_workbook_fixture(string $slug,string $replacement='',array $overrides=[]): string {
    $main = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    $package = 'http://schemas.openxmlformats.org/package/2006/relationships';
    $office = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    $inline = static fn($ref,$v)=>'<c r="'.$ref.'" t="inlineStr"><is><t>'.htmlspecialchars($v,ENT_XML1).'</t></is></c>';
    $data = '<row r="1">'.$inline('A1','Read below').'</row><row r="2">'.$inline('A2','slug').$inline('B2','title').$inline('C2','value').$inline('D2','empty').'</row>'
        .'<row r="3">'.$inline('A3',$slug).'<c r="B3" t="s"><v>0</v></c>'.($replacement?:'<c r="C3"><v>12345678901234567890.0010</v></c>').'</row>';
    $entries = [
        '[Content_Types].xml'=>'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/></Types>',
        '_rels/.rels'=>'<Relationships xmlns="'.$package.'"><Relationship Id="doc" Type="'.$office.'/officeDocument" Target="xl/workbook.xml"/></Relationships>',
        'xl/workbook.xml'=>'<workbook xmlns="'.$main.'" xmlns:r="'.$office.'"><sheets><sheet name="Notes" r:id="notes"/><sheet name="Catalog 02" r:id="records"/><sheet name="Hidden" state="hidden" r:id="hidden"/></sheets></workbook>',
        'xl/_rels/workbook.xml.rels'=>'<Relationships xmlns="'.$package.'"><Relationship Id="records" Type="'.$office.'/worksheet" Target="/xl/worksheets/records.xml"/><Relationship Id="notes" Type="'.$office.'/worksheet" Target="worksheets/notes.xml"/><Relationship Id="s" Type="'.$office.'/sharedStrings" Target="sharedStrings.xml"/><Relationship Id="style" Type="'.$office.'/styles" Target="styles.xml"/></Relationships>',
        'xl/sharedStrings.xml'=>'<sst xmlns="'.$main.'"><si><r><t>Résumé</t></r><r><t xml:space="preserve"> &amp; catalog</t></r></si></sst>',
        'xl/styles.xml'=>'<styleSheet xmlns="'.$main.'"><cellXfs><xf numFmtId="0"/><xf numFmtId="14"/></cellXfs></styleSheet>',
        'xl/worksheets/notes.xml'=>'<worksheet xmlns="'.$main.'"><sheetData/></worksheet>',
        'xl/worksheets/records.xml'=>'<worksheet xmlns="'.$main.'"><sheetData>'.$data.'</sheetData></worksheet>',
    ];
    $path = tempnam(sys_get_temp_dir(),'rpi-sheet');
    try {
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE)!==true) throw new RuntimeException('Cannot create workbook fixture.');
        foreach ($overrides+$entries as $name=>$xml) $zip->addFromString($name,$xml);
        if (!$zip->close()) throw new RuntimeException('Cannot write workbook fixture.');
        return file_get_contents($path);
    } finally { unlink($path); }
}
