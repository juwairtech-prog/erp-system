<?php

namespace App\Modules\Reports\Services;

use Illuminate\Validation\ValidationException;
use SimpleXMLElement;
use ZipArchive;

/** يقرأ الورقة الأولى من ملف Excel (xlsx) أو ملف CSV إلى صفوف نصية. */
class SheetReader
{
    private const MAX_BYTES = 60_000_000;

    /** @return list<list<string>> */
    public function rows(string $path, string $extension): array
    {
        return $extension === 'xlsx' ? $this->xlsx($path) : $this->csv($path);
    }

    private function csv(string $path): array
    {
        $text = file_get_contents($path);
        $text = str_starts_with($text, "\xEF\xBB\xBF") ? substr($text, 3) : $text;
        if (! mb_check_encoding($text, 'UTF-8')) {
            // CSV القديم من Excel العربي
            $text = iconv('WINDOWS-1256', 'UTF-8//IGNORE', $text);
        }
        $first = strtok($text, "\n") ?: '';
        $separator = collect([',', ';', "\t"])->sortByDesc(fn ($s) => substr_count($first, $s))->first();
        $file = fopen('php://temp', 'r+');
        fwrite($file, $text);
        rewind($file);
        $rows = [];
        while (($row = fgetcsv($file, null, $separator, '"', '')) !== false) {
            $rows[] = array_map(fn ($v) => trim((string) $v), $row);
        }

        return $rows;
    }

    private function xlsx(string $path): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            $this->fail();
        }
        $xml = function (string $name) use ($zip): ?SimpleXMLElement {
            $stat = $zip->statName($name);
            if (! $stat) {
                return null;
            }
            if ($stat['size'] > self::MAX_BYTES) {
                $this->fail();
            }

            return simplexml_load_string($zip->getFromName($name), options: LIBXML_NONET) ?: null;
        };
        $shared = [];
        foreach ($xml('xl/sharedStrings.xml')?->si ?? [] as $si) {
            $shared[] = isset($si->t) ? (string) $si->t : implode('', array_map(fn ($r) => (string) $r->t, iterator_to_array($si->r, false)));
        }
        $target = 'xl/worksheets/sheet1.xml';
        $book = $xml('xl/workbook.xml');
        $links = $xml('xl/_rels/workbook.xml.rels');
        if ($book && $links && isset($book->sheets->sheet[0])) {
            $id = (string) $book->sheets->sheet[0]->attributes('r', true)['id'];
            foreach ($links->Relationship as $link) {
                if ((string) $link['Id'] === $id) {
                    $target = str_starts_with((string) $link['Target'], '/') ? ltrim((string) $link['Target'], '/') : 'xl/'.$link['Target'];
                }
            }
        }
        $sheet = $xml($target) ?? $this->fail();
        $rows = [];
        foreach ($sheet->sheetData->row as $row) {
            $cells = [];
            foreach ($row->c as $c) {
                $column = 0;
                foreach (str_split(preg_replace('/\d/', '', (string) $c['r'])) as $letter) {
                    $column = $column * 26 + ord($letter) - 64;
                }
                if ($column < 1 || $column > 100) {
                    continue;
                }
                $value = match ((string) $c['t']) {
                    's' => $shared[(int) $c->v] ?? '', 'inlineStr' => (string) $c->is->t, 'e' => '', default => (string) $c->v,
                };
                // Excel يكتب بعض الأرقام هكذا: 1.23E+5
                $cells[$column - 1] = trim((string) $c['t'] === '' && is_numeric($value) && stripos($value, 'e') !== false ? rtrim(rtrim(number_format((float) $value, 6, '.', ''), '0'), '.') : $value);
            }
            $rows[(int) $row['r'] - 1] = $cells ? array_replace(array_fill(0, max(array_keys($cells)) + 1, ''), $cells) : [];
        }
        $zip->close();

        return $rows ? array_replace(array_fill(0, max(array_keys($rows)) + 1, []), $rows) : [];
    }

    private function fail(): never
    {
        throw ValidationException::withMessages(['file' => __('تعذرت قراءة الملف. احفظه من Excel بصيغة xlsx أو CSV ثم أعد المحاولة.')]);
    }
}
