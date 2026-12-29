<?php

namespace App\Modules\Office\Services;

use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\StoredFile;
use App\Modules\Core\Services\Storage;
use TCPDF;
use ZipArchive;

/** خطاب على ورق الشركة: شعارها وبياناتها في الأعلى والأسفل. يُصدَّر PDF أو Word من المحتوى نفسه. */
class LetterDocument
{
    private const MM = 36000;

    public function __construct(private Storage $storage) {}

    /** بيانات الشركة لكل المستندات. @return array<string, ?string> */
    public static function brand(): array
    {
        $s = Setting::whereIn('key', ['company_name', 'company_name_en', 'cr_number', 'company_tax_number', 'company_address', 'company_phone', 'company_email', 'company_website', 'brand_color', 'letter_footer', 'logo_file', 'stamp_file'])->pluck('value', 'key')->all();

        return $s + array_fill_keys(['company_name', 'company_name_en', 'cr_number', 'company_tax_number', 'company_address', 'company_phone', 'company_email', 'company_website', 'letter_footer', 'logo_file', 'stamp_file'], null) + ['brand_color' => '#16324f'];
    }

    /**
     * @param array{title: string, date: string, number?: ?string, recipient?: ?string, body: string, sign: list<string>, stamp?: bool} $doc
     */
    public function pdf(array $doc): string
    {
        $b = self::brand();
        defined('K_PATH_FONTS') || define('K_PATH_FONTS', resource_path('fonts/'));
        [$r, $g, $bl] = sscanf($b['brand_color'], '#%02x%02x%02x');
        $pdf = new class($b, $this->image($b['logo_file']), [$r, $g, $bl], self::lines($b)) extends TCPDF
        {
            public function __construct(private array $b, private ?array $logo, private array $color, private array $foot)
            {
                parent::__construct('P', 'mm', 'A4', true, 'UTF-8');
            }

            public function Header(): void
            {
                if ($this->logo) {
                    [$w, $h] = LetterDocument::fit($this->logo, 45, 24);
                    $this->Image('@'.$this->logo['content'], 20, 10 + (24 - $h) / 2, $w, $h);
                }
                $this->setTextColor(...$this->color);
                $this->setFont('amiri', 'B', 17);
                $this->setXY(70, 11);
                $this->Cell(120, 9, (string) $this->b['company_name'], 0, 2, 'R');
                if ($this->b['company_name_en']) {
                    $this->setFont('amiri', '', 12);
                    $this->Cell(120, 6, $this->b['company_name_en'], 0, 2, 'R');
                }
                $this->setDrawColor(...$this->color);
                $this->setLineWidth(0.5);
                $this->Line(20, 37, 190, 37);
                $this->setTextColor(0, 0, 0);
            }

            public function Footer(): void
            {
                $this->setDrawColor(...$this->color);
                $this->setLineWidth(0.3);
                $y = 297 - 12 - 5 * count($this->foot);
                $this->Line(20, $y, 190, $y);
                $this->setFont('amiri', '', 9.5);
                $this->setTextColor(80, 80, 80);
                $this->setXY(20, $y + 1);
                foreach ($this->foot as $line) {
                    $this->Cell(170, 5, LetterDocument::marks($line), 0, 1, 'C');
                }
            }
        };
        $pdf->setCreator((string) $b['company_name']);
        $pdf->setAuthor((string) $b['company_name']);
        $pdf->setTitle($doc['title']);
        $pdf->setMargins(20, 44, 20);
        $pdf->setAutoPageBreak(false);
        $pdf->AddPage();
        $pdf->setFont('amiri', '', 12);
        $bottom = 297 - 18 - 5 * count(self::lines($b));
        $write = function (string $text, string $align = 'R', float $size = 13, string $style = '') use ($pdf, $bottom) {
            $rtl = (bool) preg_match('/\p{Arabic}/u', $text);
            $pdf->setFont('amiri', $style, $size);
            // السطور تُقسم هنا، فلا تضيع فقرة تقع بين صفحتين
            $height = $size * 0.5;
            foreach (self::wrap($pdf, $text, 166) as $line) {
                if ($pdf->GetY() + $height > $bottom) {
                    $pdf->AddPage();
                }
                // الاتجاه صريح، فلا ينقلب سطر عربي يبدأ بكلمة إنجليزية
                $pdf->setRTL($rtl);
                $pdf->setX(20);
                $pdf->Cell(170, $height, $rtl ? "\u{202B}".self::isolate($line)."\u{202C}" : $line, 0, 1, $align === 'C' ? 'C' : ($rtl ? 'R' : 'L'));
                $pdf->setRTL(false);
            }
        };
        foreach (array_filter(['التاريخ' => $doc['date'], 'الرقم' => $doc['number'] ?? null]) as $label => $value) {
            $write("$label: $value", size: 12);
        }
        $pdf->Ln(5);
        filled($doc['recipient'] ?? null) && $write($doc['recipient'], size: 14, style: 'B');
        $pdf->Ln(4);
        $write($doc['title'], 'C', 16, 'B');
        $pdf->Ln(5);
        foreach (explode("\n", str_replace("\r", '', $doc['body'])) as $p) {
            trim($p) === '' ? $pdf->Ln(4) : $write($p, size: 13.5);
        }
        $pdf->Ln(12);
        // التوقيع والختم لا ينفصلان عن بعضهما في صفحتين
        if ($pdf->GetY() + 36 > $bottom) {
            $pdf->AddPage();
        }
        $y = $pdf->GetY();
        foreach ($doc['sign'] as $i => $line) {
            // جهة اليسار، وهي نهاية السطر العربي
            $pdf->setXY(20, $y + 8 * $i);
            $pdf->setFont('amiri', $i ? '' : 'B', 13);
            $pdf->Cell(80, 8, self::marks($line), 0, 0, 'C');
        }
        if (($doc['stamp'] ?? false) && ($stamp = $this->image($b['stamp_file']))) {
            [$w, $h] = self::fit($stamp, 38, 32);
            $pdf->Image('@'.$stamp['content'], 110, $y, $w, $h);
        }

        return $pdf->Output('', 'S');
    }

    public function docx(array $doc): string
    {
        $b = self::brand();
        $color = strtoupper(ltrim($b['brand_color'], '#'));
        $logo = $this->image($b['logo_file']);
        $stamp = ($doc['stamp'] ?? false) ? $this->image($b['stamp_file']) : null;
        $path = tempnam(sys_get_temp_dir(), 'doc');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $ns = 'xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture"';
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $rel = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $types = '';
        foreach (array_filter([$logo, $stamp]) as $im) {
            $types .= str_contains($types, "\"$im[ext]\"") ? '' : "<Default Extension=\"$im[ext]\" ContentType=\"$im[mime]\"/>";
        }
        $zip->addFromString('[Content_Types].xml', $xml.'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>'.$types
            .'<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/><Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/><Override PartName="/word/header1.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.header+xml"/><Override PartName="/word/footer1.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.footer+xml"/><Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/></Types>');
        $zip->addFromString('_rels/.rels', $xml.'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="'.$rel.'/officeDocument" Target="word/document.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/></Relationships>');
        $zip->addFromString('docProps/core.xml', $xml.'<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/"><dc:title>'.self::e($doc['title']).'</dc:title><dc:creator>'.self::e((string) $b['company_name']).'</dc:creator></cp:coreProperties>');
        $zip->addFromString('word/styles.xml', $xml."<w:styles $ns><w:docDefaults><w:rPrDefault><w:rPr><w:rFonts w:ascii=\"Arial\" w:hAnsi=\"Arial\" w:cs=\"Arial\" w:eastAsia=\"Arial\"/><w:sz w:val=\"24\"/><w:szCs w:val=\"24\"/><w:lang w:val=\"en-US\" w:bidi=\"ar-SA\"/></w:rPr></w:rPrDefault><w:pPrDefault><w:pPr><w:spacing w:after=\"120\" w:line=\"324\" w:lineRule=\"auto\"/></w:pPr></w:pPrDefault></w:docDefaults>"
            .'<w:style w:type="paragraph" w:default="1" w:styleId="Normal"><w:name w:val="Normal"/></w:style><w:style w:type="paragraph" w:styleId="Title"><w:name w:val="Title"/><w:basedOn w:val="Normal"/><w:pPr><w:keepNext/><w:spacing w:before="240" w:after="240"/><w:jc w:val="center"/></w:pPr><w:rPr><w:b/><w:bCs/><w:sz w:val="30"/><w:szCs w:val="30"/></w:rPr></w:style></w:styles>');
        $rels = fn (array $items) => $xml.'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.implode('', array_map(fn ($i) => "<Relationship Id=\"$i[0]\" Type=\"$rel/$i[1]\" Target=\"$i[2]\"/>", $items)).'</Relationships>';

        // رأس الصفحة: الاسم في اليمين والشعار في اليسار
        $noBorder = '<w:tblBorders>'.implode('', array_map(fn ($s) => "<w:$s w:val=\"nil\"/>", ['top', 'left', 'bottom', 'right', 'insideH', 'insideV'])).'</w:tblBorders>';
        $header = '<w:tbl><w:tblPr><w:bidiVisual/><w:tblW w:w="9638" w:type="dxa"/>'.$noBorder.'<w:tblLayout w:type="fixed"/></w:tblPr><w:tblGrid><w:gridCol w:w="6638"/><w:gridCol w:w="3000"/></w:tblGrid><w:tr><w:tc><w:tcPr><w:tcW w:w="6638" w:type="dxa"/><w:vAlign w:val="center"/></w:tcPr>'
            .self::p((string) $b['company_name'], '<w:spacing w:after="0"/>', "<w:b/><w:bCs/><w:color w:val=\"$color\"/><w:sz w:val=\"32\"/><w:szCs w:val=\"32\"/>")
            .($b['company_name_en'] ? '<w:p><w:pPr><w:spacing w:after="0"/><w:jc w:val="right"/></w:pPr><w:r><w:rPr><w:color w:val="'.$color.'"/></w:rPr><w:t>'.self::e($b['company_name_en']).'</w:t></w:r></w:p>' : '')
            .'</w:tc><w:tc><w:tcPr><w:tcW w:w="3000" w:type="dxa"/><w:vAlign w:val="center"/></w:tcPr><w:p><w:pPr><w:bidi/><w:spacing w:after="0"/><w:jc w:val="end"/></w:pPr>'.($logo ? self::picture($logo, 'rId1', 1, 45, 24, 'الشعار') : '').'</w:p></w:tc></w:tr></w:tbl>'
            ."<w:p><w:pPr><w:pBdr><w:bottom w:val=\"single\" w:sz=\"12\" w:space=\"1\" w:color=\"$color\"/></w:pBdr><w:spacing w:after=\"120\" w:line=\"120\" w:lineRule=\"exact\"/></w:pPr></w:p>";
        $zip->addFromString('word/header1.xml', $xml."<w:hdr $ns>$header</w:hdr>");
        $foot = '';
        foreach (self::lines($b) as $i => $line) {
            $foot .= self::p($line, ($i ? '' : "<w:pBdr><w:top w:val=\"single\" w:sz=\"6\" w:space=\"4\" w:color=\"$color\"/></w:pBdr>").'<w:spacing w:after="0"/><w:jc w:val="center"/>', '<w:color w:val="505050"/><w:sz w:val="17"/><w:szCs w:val="17"/>');
        }
        $zip->addFromString('word/footer1.xml', $xml."<w:ftr $ns>".($foot ?: '<w:p/>').'</w:ftr>');
        if ($logo) {
            $zip->addFromString("word/media/logo.$logo[ext]", $logo['content']);
            $zip->addFromString('word/_rels/header1.xml.rels', $rels([['rId1', 'image', "media/logo.$logo[ext]"]]));
        }

        $body = '';
        foreach (array_filter(['التاريخ' => $doc['date'], 'الرقم' => $doc['number'] ?? null]) as $label => $value) {
            $body .= self::p("$label: $value", '<w:spacing w:after="0"/>');
        }
        $body .= filled($doc['recipient'] ?? null) ? self::p($doc['recipient'], '<w:spacing w:before="240"/>', '<w:b/><w:bCs/>') : '';
        $body .= self::p($doc['title'], '<w:pStyle w:val="Title"/>');
        foreach (preg_split('/\n+/', trim(str_replace("\r", '', $doc['body']))) as $p) {
            $body .= self::p($p, '<w:jc w:val="both"/>');
        }
        foreach ($doc['sign'] as $i => $line) {
            $body .= self::p($line, ($i < count($doc['sign']) - 1 ? '<w:keepNext/>' : '').'<w:spacing w:before="'.($i ? 0 : 480).'" w:after="60"/><w:ind w:start="4800"/><w:jc w:val="center"/>', $i ? '' : '<w:b/><w:bCs/>');
        }
        $links = [['rId1', 'styles', 'styles.xml'], ['rId2', 'header', 'header1.xml'], ['rId3', 'footer', 'footer1.xml']];
        if ($stamp) {
            $body .= '<w:p><w:pPr><w:bidi/></w:pPr>'.self::picture($stamp, 'rId4', 2, 38, 32, 'الختم').'</w:p>';
            $links[] = ['rId4', 'image', "media/stamp.$stamp[ext]"];
            $zip->addFromString("word/media/stamp.$stamp[ext]", $stamp['content']);
        }
        $zip->addFromString('word/document.xml', $xml."<w:document $ns><w:body>$body<w:sectPr><w:headerReference w:type=\"default\" r:id=\"rId2\"/><w:footerReference w:type=\"default\" r:id=\"rId3\"/><w:pgSz w:w=\"11906\" w:h=\"16838\"/><w:pgMar w:top=\"1134\" w:right=\"1134\" w:bottom=\"1134\" w:left=\"1134\" w:header=\"567\" w:footer=\"454\" w:gutter=\"0\"/><w:bidi/></w:sectPr></w:body></w:document>");
        $zip->addFromString('word/_rels/document.xml.rels', $rels($links));
        $zip->close();
        $content = file_get_contents($path);
        unlink($path);

        return $content;
    }

    /** @return array{string, string} المحتوى ونوعه */
    public function make(array $doc, string $format): array
    {
        return $format === 'pdf' ? [$this->pdf($doc), 'application/pdf'] : [$this->docx($doc), 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'];
    }

    public function download(array $doc, string $format, string $name)
    {
        [$content, $mime] = $this->make($doc, $format);
        $name = trim(preg_replace('/[\/\\\\"<>|:*?\x00-\x1f]+/u', ' ', $name)).'.'.$format;

        return response($content, 200, ['Content-Type' => $mime, 'Cache-Control' => 'private, no-store', 'Content-Disposition' => "attachment; filename=\"letter.$format\"; filename*=UTF-8''".rawurlencode($name)]);
    }

    /** أبعاد الصورة بالمليمتر داخل مساحة محددة. @return array{float, float} */
    public static function fit(array $image, float $w, float $h): array
    {
        $scale = min($w / $image['w'], $h / $image['h']);

        return [$image['w'] * $scale, $image['h'] * $scale];
    }

    /** يحفظ اتجاه الأرقام والكلمات الإنجليزية داخل السطر العربي. */
    public static function marks(string $text): string
    {
        return preg_match('/\p{Arabic}/u', $text) ? self::isolate($text) : $text;
    }

    /** @return list<string> */
    private static function wrap(TCPDF $pdf, string $text, float $width): array
    {
        $lines = [''];
        // الحروف العربية المتصلة أضيق من المنفصلة، فيُقاس السطر بعد وصلها
        $measure = fn (string $t) => $pdf->GetStringWidth(preg_match('/\p{Arabic}/u', $t) ? (new \Com\Tecnick\Unicode\Bidi($t, null, null, 'R'))->getString() : $t);
        foreach (preg_split('/[ \t]+/u', trim($text)) as $word) {
            // كلمة أطول من السطر، مثل رابط طويل، تُقطع
            $pieces = $measure($word) > $width ? mb_str_split($word, 40) : [$word];
            foreach ($pieces as $piece) {
                $last = array_key_last($lines);
                $try = $lines[$last] === '' ? $piece : $lines[$last].' '.$piece;
                $lines[$last] === '' || $measure($try) <= $width ? $lines[$last] = $try : $lines[] = $piece;
            }
        }

        return $lines;
    }

    private static function isolate(string $text): string
    {
        return preg_replace('/[0-9A-Za-z+][!-~]*[0-9A-Za-z%](?: [0-9A-Za-z][!-~]*[0-9A-Za-z%])*/', "\u{202A}$0\u{202C}", $text);
    }

    /** @return list<string> سطور أسفل الصفحة */
    private static function lines(array $b): array
    {
        return array_values(array_filter([
            implode('  |  ', array_filter([$b['cr_number'] ? 'السجل التجاري: '.$b['cr_number'] : null, $b['company_tax_number'] ? 'الرقم الضريبي: '.$b['company_tax_number'] : null, $b['company_address']])),
            implode('  |  ', array_filter([$b['company_phone'] ? 'هاتف: '.$b['company_phone'] : null, $b['company_email'], $b['company_website']])), $b['letter_footer'],
        ]));
    }

    private function image(?string $id): ?array
    {
        $file = $id ? StoredFile::find((int) $id) : null;
        $content = $file ? rescue(fn () => $this->storage->content($file)) : null;
        $size = $content ? @getimagesizefromstring($content) : null;

        return $size ? ['content' => $content, 'w' => $size[0], 'h' => $size[1], 'mime' => $file->mime, 'ext' => $file->mime === 'image/png' ? 'png' : 'jpeg'] : null;
    }

    private static function p(string $text, string $pPr = '', string $rPr = ''): string
    {
        $rtl = (bool) preg_match('/\p{Arabic}/u', $text);
        // ترتيب العناصر ثابت في معيار Word
        $order = ['pStyle', 'keepNext', 'pBdr', 'bidi', 'spacing', 'ind', 'jc'];
        preg_match_all('/<w:(\w+)(?:\s[^>]*)?\/>|<w:(pBdr)>.*?<\/w:pBdr>/', $pPr, $m, PREG_SET_ORDER);
        $parts = $rtl ? ['bidi' => '<w:bidi/>'] : [];
        foreach ($m as $x) {
            $parts[$x[2] ?? $x[1]] = $x[0];
        }
        uksort($parts, fn ($a, $b) => array_search($a, $order, true) <=> array_search($b, $order, true));
        $runs = '';
        // الإنجليزي والأرقام في مقطع مستقل، فلا ينقلب ترتيبها
        foreach (preg_split('/([0-9A-Za-z+][!-~]*[0-9A-Za-z%](?: [0-9A-Za-z][!-~]*[0-9A-Za-z%])*)/', $text, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) as $part) {
            $latin = preg_match('/^[ -~]*[0-9A-Za-z][ -~]*$/', $part);
            $runs .= '<w:r><w:rPr>'.$rPr.($rtl && ! $latin ? '<w:rtl/>' : '').'</w:rPr><w:t xml:space="preserve">'.($rtl && $latin ? "\u{200E}".self::e($part)."\u{200E}" : self::e($part)).'</w:t></w:r>';
        }

        return '<w:p><w:pPr>'.implode('', $parts).'</w:pPr>'.$runs.'</w:p>';
    }

    private static function picture(array $im, string $rid, int $id, float $maxW, float $maxH, string $alt): string
    {
        [$w, $h] = array_map(fn ($v) => (int) round($v * self::MM), self::fit($im, $maxW, $maxH));

        return "<w:r><w:drawing><wp:inline distT=\"0\" distB=\"0\" distL=\"0\" distR=\"0\"><wp:extent cx=\"$w\" cy=\"$h\"/><wp:docPr id=\"$id\" name=\"image$id\" descr=\"$alt\"/><a:graphic><a:graphicData uri=\"http://schemas.openxmlformats.org/drawingml/2006/picture\"><pic:pic><pic:nvPicPr><pic:cNvPr id=\"$id\" name=\"image$id\"/><pic:cNvPicPr/></pic:nvPicPr><pic:blipFill><a:blip r:embed=\"$rid\"/><a:stretch><a:fillRect/></a:stretch></pic:blipFill><pic:spPr><a:xfrm><a:off x=\"0\" y=\"0\"/><a:ext cx=\"$w\" cy=\"$h\"/></a:xfrm><a:prstGeom prst=\"rect\"><a:avLst/></a:prstGeom></pic:spPr></pic:pic></a:graphicData></a:graphic></wp:inline></w:drawing></w:r>";
    }

    private static function e(string $v): string
    {
        return htmlspecialchars(preg_replace('/[\x00-\x08\x0b\x0c\x0e-\x1f]/', '', $v), ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
