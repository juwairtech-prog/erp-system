<?php

namespace App\Modules\Reports\Services;

use App\Modules\Inventory\Models\ItemCategory;
use App\Modules\Inventory\Models\Unit;
use App\Modules\Inventory\Support\Barcode;
use ZipArchive;

/**
 * قالب Excel للاستيراد: كل عنوان في عموده، وقوائم اختيار، وشرح عند كل خانة، ودالة باركود جاهزة في كل صف.
 */
class ImportTemplate
{
    /** العرض، والنوع (نص أو رقم)، والشرح، والمثال. */
    private const HELP = [
        'code' => [18, 'text', 'رمز الصنف أو رقم القطعة. لا يتكرر.', '04465-60280'], 'name' => [32, 'text', 'الاسم كما يظهر في الفاتورة وكشف الحساب.', 'فحمات أمامية'],
        'unit' => [12, 'text', 'اختر من القائمة. الفارغ يعني حبة.', 'طقم'], 'category' => [18, 'text', 'اختر من القائمة أو اكتب تصنيفًا جديدًا.', 'فرامل'], 'brand' => [16, 'text', 'الشركة المصنعة.', 'Toyota'],
        'barcode' => [20, 'text', 'اكتب باركود المصنع أو امسحه. وإن لم يوجد فاختر «نعم» في العمود التالي، فتكتبه الدالة.', ''], 'make' => [15, 'text', 'اختر «نعم» ليظهر باركود جديد في عمود الباركود.', 'نعم'],
        'numbers' => [26, 'text', 'أرقام أخرى للقطعة، وبينها فاصلة.', '0446560280، D2228'], 'reorder' => [12, 'number', 'ينبهك النظام عندما يصل الرصيد إليها.', '5'], 'retail' => [14, 'number', 'السعر قبل الضريبة بعملة الفرع.', '220'],
        'wholesale' => [14, 'number', 'السعر قبل الضريبة بعملة الفرع.', '195'], 'quantity' => [16, 'number', 'الموجود الآن في المستودع. لا يُقبل لصنف له حركة سابقة.', '12'], 'cost' => [14, 'number', 'مطلوبة مع الكمية الافتتاحية.', '140'],
        'phone' => [18, 'text', 'رقم الهاتف.', '0500000000'], 'tax_number' => [20, 'text', 'الرقم الضريبي إن وجد.', ''], 'address' => [30, 'text', 'العنوان.', 'جدة، حي النزهة'],
        'days' => [18, 'number', 'عدد الأيام المسموحة للسداد. الفارغ يعني نقدًا.', '30'], 'balance' => [18, 'number', 'الموجب: العميل مدين لك، أو أنت مدين للمورد. والسالب عكسه.', '1500'],
    ];

    public function build(string $type): string
    {
        $columns = Importer::COLUMNS[$type];
        $keys = array_keys($columns);
        $required = array_slice($keys, 0, $type === 'items' ? 2 : 1);
        $last = Importer::MAX + 1;
        $lists = $type === 'items' ? ['unit' => Unit::orderBy('id')->pluck('name')->map(fn ($u) => __($u))->all(), 'category' => ItemCategory::orderBy('name')->pluck('name')->all(), 'make' => [__('نعم'), __('لا')]] : [];

        $cols = $head = $checks = '';
        foreach ($keys as $i => $k) {
            [$width, $kind, $about] = self::HELP[$k];
            $n = $i + 1;
            $at = $this->letter($i);
            $cols .= "<col min=\"$n\" max=\"$n\" width=\"$width\" style=\"".($kind === 'text' ? 3 : 4).'" customWidth="1"/>';
            $head .= $this->cell("{$at}1", __($columns[$k]), in_array($k, $required, true) ? 2 : 1);
            $prompt = ' allowBlank="1" showInputMessage="1" promptTitle="'.$this->x(mb_substr(__($columns[$k]), 0, 32)).'" prompt="'.$this->x(mb_substr(__($about), 0, 250))."\" sqref=\"{$at}2:$at$last\"";
            $list = $lists[$k] ?? [];
            $checks .= match (true) {
                // التصنيف يقبل اسمًا جديدًا، والوحدة من القائمة فقط
                $list !== [] => '<dataValidation type="list"'.($k === 'category' ? '' : ' showErrorMessage="1" errorTitle="'.$this->x(__('قيمة غير معروفة')).'" error="'.$this->x(__('اختر من القائمة.')).'"').$prompt.'><formula1>Lists!$'.($c = $this->letter(array_search($k, array_keys($lists), true))).'$1:$'.$c.'$'.count($list).'</formula1></dataValidation>',
                $kind === 'number' && $k !== 'balance' => '<dataValidation type="decimal" operator="greaterThanOrEqual" showErrorMessage="1" errorTitle="'.$this->x(__('قيمة غير صحيحة')).'" error="'.$this->x(__('اكتب رقمًا، صفرًا أو أكبر.')).'"'.$prompt.'><formula1>0</formula1></dataValidation>',
                $kind === 'number' => '<dataValidation type="decimal" operator="between" showErrorMessage="1" errorTitle="'.$this->x(__('قيمة غير صحيحة')).'" error="'.$this->x(__('اكتب رقمًا.')).'"'.$prompt.'><formula1>-999999999999</formula1><formula2>999999999999</formula2></dataValidation>',
                default => "<dataValidation$prompt/>",
            };
        }
        $rows = '';
        if ($type === 'items') {
            // الرقم ثابت داخل دالة كل صف، فلا يتغير بالفرز أو بحذف صفوف أخرى
            [$b, $m] = [$this->letter(array_search('barcode', $keys, true)), $this->letter(array_search('make', $keys, true))];
            foreach (Barcode::reserve(Importer::MAX) as $i => $code) {
                $r = $i + 2;
                $rows .= "<row r=\"$r\"><c r=\"$b$r\" s=\"3\" t=\"str\"><f>IF($m$r=\"".$this->x(__('نعم'))."\",\"$code\",\"\")</f><v></v></c></row>";
            }
        }
        $rtl = app()->getLocale() === 'ar' ? ' rightToLeft="1"' : '';
        $data = $this->sheet("<sheetViews><sheetView$rtl workbookViewId=\"0\" tabSelected=\"1\"><pane ySplit=\"1\" topLeftCell=\"A2\" activePane=\"bottomLeft\" state=\"frozen\"/><selection pane=\"bottomLeft\" activeCell=\"A2\" sqref=\"A2\"/></sheetView></sheetViews><cols>$cols</cols>"
            ."<sheetData><row r=\"1\" ht=\"26\" customHeight=\"1\">$head</row>$rows</sheetData><dataValidations count=\"".count($keys)."\">$checks</dataValidations>");

        $guide = [[[__('العمود'), 1], [__('مطلوب؟'), 1], [__('الشرح'), 1], [__('مثال'), 1]]];
        foreach ($keys as $k) {
            $guide[] = [[__($columns[$k]), 5], [in_array($k, $required, true) ? __('نعم') : __('اختياري'), 0], [__(self::HELP[$k][2]), 5], [self::HELP[$k][3] === '' ? '' : __(self::HELP[$k][3]), 3]];
        }
        $guide[] = [];
        foreach ([__('املأ الورقة الأولى فقط، ولا تغيّر عناوينها. تستطيع حذف الأعمدة الاختيارية التي لا تحتاج إليها.'), __('العناوين الذهبية مطلوبة، والزرقاء اختيارية.'), __('إن لصقت بيانات من ملف آخر فاستخدم «لصق القيم» حتى لا تضيع القوائم.')] as $tip) {
            $guide[] = [[$tip, 0]];
        }
        $names = array_values($lists);
        $table = [];
        for ($i = 0, $n = max([0, ...array_map('count', $names)]); $i < $n; $i++) {
            $table[] = array_map(fn ($l) => [$l[$i] ?? '', 0], $names);
        }

        return $this->zip([
            'xl/worksheets/sheet1.xml' => $data,
            'xl/worksheets/sheet2.xml' => $this->sheet("<sheetViews><sheetView$rtl workbookViewId=\"0\"/></sheetViews><cols><col min=\"1\" max=\"1\" width=\"24\" customWidth=\"1\"/><col min=\"2\" max=\"2\" width=\"12\" customWidth=\"1\"/><col min=\"3\" max=\"3\" width=\"70\" customWidth=\"1\"/><col min=\"4\" max=\"4\" width=\"24\" customWidth=\"1\"/></cols><sheetData>".$this->rows($guide).'</sheetData>'),
            'xl/worksheets/sheet3.xml' => $this->sheet('<sheetData>'.$this->rows($table).'</sheetData>'),
        ], [['items' => __('الأصناف'), 'customers' => __('العملاء'), 'suppliers' => __('الموردون')][$type], __('الشرح')]);
    }

    /** @param list<list<array{string, int}>> $rows النص ورقم التنسيق */
    private function rows(array $rows): string
    {
        $out = '';
        foreach ($rows as $r => $cells) {
            $out .= '<row r="'.($r + 1).'">'.implode('', array_map(fn ($c, $i) => $c[0] === '' ? '' : $this->cell($this->letter($i).($r + 1), $c[0], $c[1]), $cells, array_keys($cells))).'</row>';
        }

        return $out;
    }

    private function cell(string $at, string $text, int $style): string
    {
        return "<c r=\"$at\" s=\"$style\" t=\"inlineStr\"><is><t xml:space=\"preserve\">".$this->x($text).'</t></is></c>';
    }

    private function sheet(string $body): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'.$body.'</worksheet>';
    }

    private function letter(int $i): string
    {
        return chr(65 + $i);
    }

    private function x(string $s): string
    {
        return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private function zip(array $parts, array $names): string
    {
        $h = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $main = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        $rel = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $font = fn (string $extra) => "<font>$extra<sz val=\"11\"/>%s<name val=\"Arial\"/></font>";
        $fill = fn (string $c) => "<fill><patternFill patternType=\"solid\"><fgColor rgb=\"FF$c\"/><bgColor indexed=\"64\"/></patternFill></fill>";
        $parts += [
            '[Content_Types].xml' => "$h<Types xmlns=\"http://schemas.openxmlformats.org/package/2006/content-types\"><Default Extension=\"rels\" ContentType=\"application/vnd.openxmlformats-package.relationships+xml\"/><Default Extension=\"xml\" ContentType=\"application/xml\"/><Override PartName=\"/xl/workbook.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml\"/>"
                .implode('', array_map(fn ($n) => "<Override PartName=\"/xl/worksheets/sheet$n.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml\"/>", [1, 2, 3])).'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>',
            '_rels/.rels' => "$h<Relationships xmlns=\"http://schemas.openxmlformats.org/package/2006/relationships\"><Relationship Id=\"rId1\" Type=\"$rel/officeDocument\" Target=\"xl/workbook.xml\"/></Relationships>",
            // تُحسب الدوال عند الفتح، لأن الملف يُحفظ بلا نتائج
            'xl/workbook.xml' => "$h<workbook xmlns=\"$main\" xmlns:r=\"$rel\"><sheets><sheet name=\"{$this->x($names[0])}\" sheetId=\"1\" r:id=\"rId1\"/><sheet name=\"{$this->x($names[1])}\" sheetId=\"2\" r:id=\"rId2\"/><sheet name=\"Lists\" sheetId=\"3\" state=\"hidden\" r:id=\"rId3\"/></sheets><calcPr calcId=\"191029\" fullCalcOnLoad=\"1\"/></workbook>",
            'xl/_rels/workbook.xml.rels' => "$h<Relationships xmlns=\"http://schemas.openxmlformats.org/package/2006/relationships\">".implode('', array_map(fn ($n) => "<Relationship Id=\"rId$n\" Type=\"$rel/worksheet\" Target=\"worksheets/sheet$n.xml\"/>", [1, 2, 3]))."<Relationship Id=\"rId4\" Type=\"$rel/styles\" Target=\"styles.xml\"/></Relationships>",
            'xl/styles.xml' => "$h<styleSheet xmlns=\"$main\"><fonts count=\"3\">".sprintf($font(''), '<color rgb="FF111827"/>').sprintf($font('<b/>'), '<color rgb="FFFFFFFF"/>').sprintf($font('<b/>'), '<color rgb="FF111827"/>').'</fonts>'
                .'<fills count="4"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'.$fill('1D379F').$fill('F2C14E').'</fills><borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border><border><left style="thin"><color rgb="FFFFFFFF"/></left><right style="thin"><color rgb="FFFFFFFF"/></right><top/><bottom/><diagonal/></border></borders>'
                .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="6"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
                .'<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf><xf numFmtId="0" fontId="2" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
                .'<xf numFmtId="49" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>',
        ];
        $path = tempnam(sys_get_temp_dir(), 'xl');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        foreach ($parts as $name => $xml) {
            $zip->addFromString($name, $xml);
        }
        $zip->close();
        $bytes = file_get_contents($path);
        unlink($path);

        return $bytes;
    }
}
