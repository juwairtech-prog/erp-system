<?php

namespace Tests\Feature;

use Tests\TestCase;

class TranslationTest extends TestCase
{
    /** أي نص جديد في الشاشات يحتاج إلى ترجمة إنجليزية. */
    public function test_every_interface_text_has_an_english_translation(): void
    {
        $known = json_decode(file_get_contents(lang_path('en.json')), true);
        $missing = [];
        foreach ([resource_path('views'), app_path()] as $dir) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)) as $file) {
                $code = file_get_contents($file);
                preg_match_all("/__\\('((?:[^'\\\\]|\\\\.)*)'/u", $code, $a);
                preg_match_all('/\s(?:label|hint)="((?!\{\{)[^"]*)"/u', $code, $b);
                foreach ([...$a[1], ...$b[1]] as $text) {
                    $text = str_replace("\\'", "'", $text);
                    if (preg_match('/[\x{0621}-\x{064A}]/u', $text) && ! isset($known[$text])) {
                        $missing[$text] = $file->getFilename();
                    }
                }
            }
        }
        $this->assertSame([], $missing);
    }
}
