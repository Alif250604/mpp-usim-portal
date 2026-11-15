<?php

namespace Tests;

use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Http\UploadedFile;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Safety net: tests rebuild their database, so refuse anything but a *_test database.
        $database = (string) config('database.connections.'.config('database.default').'.database');
        if (! str_ends_with($database, '_test')) {
            throw new RuntimeException("Refusing to run tests against non-test database [{$database}].");
        }
    }

    /** The random, per-run password of factory users (never committed). */
    protected function pw(): string
    {
        return UserFactory::plainPassword();
    }

    /** A small but genuine PDF (finfo detects application/pdf from its contents). */
    protected function fakePdf(string $name = 'kertas-kerja.pdf'): UploadedFile
    {
        $pdf = "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[]/Count 0>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n";
        $path = tempnam(sys_get_temp_dir(), 'pdf');
        file_put_contents($path, $pdf);

        return new UploadedFile($path, $name, 'application/pdf', null, true);
    }

    /** A file whose name and claimed type say PDF but whose contents are an executable script. */
    protected function disguisedExecutable(): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'exe');
        file_put_contents($path, "MZ\x90\x00\x03\x00\x00\x00 not really a pdf <?php system('x'); ?>");

        return new UploadedFile($path, 'harmless.pdf', 'application/pdf', null, true);
    }
}
