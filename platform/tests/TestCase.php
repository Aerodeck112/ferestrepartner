<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Crypt;

abstract class TestCase extends BaseTestCase
{
    /** A correct "Nu sunt robot" answer (the sum asked without JavaScript), fresh for every form sent. */
    protected function human(): array
    {
        return ['hc_q' => Crypt::encryptString('7|'.(time() + 3600).'|'.uniqid('', true)), 'hc_answer' => '7'];
    }
}
