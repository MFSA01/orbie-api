<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use stdClass;

abstract class TestCase extends BaseTestCase
{
    protected const SPA = ['Origin' => 'http://localhost:5173'];

    protected function starterDesign(): stdClass
    {
        return json_decode(file_get_contents(base_path('docs/fixtures/real-assets-v1_starter_v3.json')));
    }
}
