<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    public function createApplication()
    {
        if (getenv('FASE1_DB_DESECHABLE') !== '1') {
            throw new \RuntimeException('Las pruebas requieren una base PostgreSQL desechable y FASE1_DB_DESECHABLE=1.');
        }

        return parent::createApplication();
    }
}
