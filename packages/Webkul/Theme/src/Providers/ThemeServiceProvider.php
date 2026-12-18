<?php

namespace Webkul\Theme\Providers;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Webkul\Core\Contracts\Channel;
use Webkul\Theme\Models\SectionProxy;
use Webkul\Theme\Observers\SectionObserver;
use Webkul\Theme\Repositories\SectionRepository;
use Webkul\Theme\ThemeViewFinder;
use Webkul\Theme\ViewRenderEventManager;

class ThemeServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     *
     * @return void
     */
    public function register()
    {
        include __DIR__.'/../Http/helpers.php';

        $this->app->singleton('view.finder', function ($app) {
            return new ThemeViewFinder(
                $app['files'],
                $app['config']['view.paths'],
                null
            );
        });

        $this->app->singleton(ViewRenderEventManager::class);
    }

    /**
     * Bootstrap services.
     *
     * @return void
     */
    public function boot()
    {
        $this->loadMigrationsFrom(__DIR__.'/../Database/Migrations');

        SectionProxy::observe(SectionObserver::class);

        Event::listen('core.channel.create.after', function (Channel $channel) {
            app(SectionRepository::class)->initializeDesign(
                $channel->id,
                (string) $channel->theme,
                $channel->locales->pluck('code'),
                (string) $channel->name,
                'photos',
            );
        });

        Blade::directive('bagistoVite', function ($expression) {
            return "<?php echo themes()->setBagistoVite({$expression})->toHtml(); ?>";
        });
    }
}
