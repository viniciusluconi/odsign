<?php

namespace Tests;

use App\Models\Setting;
use App\Services\FeatureManager;
use App\Support\Installation;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    /** Marca a instalação como concluída (os testes de /instalar desligam isto). */
    protected bool $installed = true;

    protected function setUp(): void
    {
        parent::setUp();
        Installation::reset();
        Tenant::clear();
        Storage::fake('local');
        Mail::fake();
        app(FeatureManager::class)->sync();
        if ($this->installed) {
            Setting::put('installed_at', now()->toIso8601String());
        }
        $this->withoutVite();
    }

    protected function fixturePdf(string $name = 'contrato.pdf'): UploadedFile
    {
        return new UploadedFile(base_path('tests/Fixtures/contrato-teste.pdf'), $name, 'application/pdf', null, true);
    }
}
