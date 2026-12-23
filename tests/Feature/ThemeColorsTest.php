<?php

namespace Tests\Feature;

use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/** As telas só usam as cores de resources/css/theme.css: a classe de outra cor não gera CSS, e o texto sai sem o destaque. */
class ThemeColorsTest extends TestCase
{
    public function test_every_color_class_exists_in_the_theme(): void
    {
        preg_match_all('/--color-([a-z0-9-]+):/', (string) file_get_contents(resource_path('css/theme.css')), $theme);
        $unknown = [];
        foreach (Finder::create()->files()->in(resource_path('js'))->name(['*.vue', '*.ts']) as $file) {
            preg_match_all('/(?<![\w-])(?:text|bg|border|outline|ring|fill|stroke|divide|decoration|from|via|to)-([a-z]+(?:-[a-z]+)*-\d{2,3})(?![\w-])/', $file->getContents(), $used);
            foreach (array_diff($used[1], $theme[1]) as $color) {
                $unknown[] = $file->getRelativePathname().': '.$color;
            }
        }

        $this->assertNotEmpty($theme[1]);
        $this->assertSame([], $unknown);
    }
}
