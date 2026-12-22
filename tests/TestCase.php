<?php

namespace Tests;

use App\Support\FormToken;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        if (in_array(strtoupper($method), ['POST', 'PUT', 'PATCH'], true)
            && is_array($parameters)
            && ! array_key_exists('_form_token', $parameters)
        ) {
            $parameters['_form_token'] = FormToken::issue(auth()->id());
        }

        return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
    }
}
