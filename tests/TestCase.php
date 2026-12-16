<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Tes upload tidak boleh menulis atau menghapus berkas pengguna di workspace.
        $root = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'epjlp-test-runtime-' . getmypid();
        $public = $root . DIRECTORY_SEPARATOR . 'public';
        $storage = $root . DIRECTORY_SEPARATOR . 'storage';
        foreach ([$public . DIRECTORY_SEPARATOR . 'build', $storage . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'public'] as $directory) {
            if (! is_dir($directory)) {
                mkdir($directory, 0777, true);
            }
        }
        $manifest = base_path('public/build/manifest.json');
        if (is_file($manifest)) {
            copy($manifest, $public . DIRECTORY_SEPARATOR . 'build' . DIRECTORY_SEPARATOR . 'manifest.json');
        }
        $this->app->usePublicPath($public);
        $this->app->useStoragePath($storage);
        config([
            'filesystems.disks.public.root' => $storage . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'public',
            'filesystems.disks.local.root' => $storage . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'private',
        ]);
    }
}
