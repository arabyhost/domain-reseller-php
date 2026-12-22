<?php

declare(strict_types=1);

namespace ArabyHost\DomainReseller\Laravel;

use ArabyHost\DomainReseller\DomainReseller;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;

/** Ask for DomainReseller in any constructor: the key comes from ARABYHOST_DOMAIN_KEY. */
final class DomainResellerServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../../config/arabyhost.php', 'arabyhost');
        $this->app->singleton(DomainReseller::class, static fn (Application $app): DomainReseller => new DomainReseller(
            (string) $app['config']['arabyhost.domain_key'],
            $app->getLocale() === 'ar' ? 'ar' : 'en',
        ));
    }

    public function boot(): void
    {
        $this->publishes([__DIR__.'/../../config/arabyhost.php' => $this->app->configPath('arabyhost.php')], 'arabyhost-config');
    }
}
