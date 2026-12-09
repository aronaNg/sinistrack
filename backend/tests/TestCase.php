<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    public function createApplication()
    {
        $app = parent::createApplication();

        // Garde-fou : on vérifie la configuration réellement chargée par Laravel,
        // avant toute migration (RefreshDatabase s'exécute après cette méthode).
        $env = $app->environment();
        $connection = $app['config']->get('database.default');
        $database = (string) $app['config']->get("database.connections.{$connection}.database");

        if ($env !== 'testing' || ! str_ends_with($database, '_test')) {
            throw new RuntimeException(
                "Tests refusés : environnement='{$env}', connexion='{$connection}', base='{$database}'. "
                .'Il faut environnement=testing et une base se terminant par _test.'
            );
        }

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();

        // Simule une requête issue de la SPA, sinon Sanctum ne démarre pas la session
        $this->withHeader('Referer', config('app.url'));
    }
}
