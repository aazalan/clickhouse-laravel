<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use ClickHouseDB\Client;


class ClickHouseServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        $this->app->singleton(Client::class, function (): Client {
            $client = new Client([
                'host' => config('clickhouse.host'),
                'port' => config('clickhouse.port'),
                'username' => config('clickhouse.username'),
                'password' => config('clickhouse.password'),
            ]);

            $client->database(config('clickhouse.database'));
            $client->setConnectTimeOut(3);
            $client->setTimeout(10);

            return $client;
        });
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        //
    }
}
