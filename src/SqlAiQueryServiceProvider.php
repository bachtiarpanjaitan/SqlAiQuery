<?php

namespace Btx\SqlAiQuery;

use Illuminate\Support\ServiceProvider;

class SqlAiQueryServiceProvider extends ServiceProvider
{
  public function boot()
  {
    $this->publishes([
      __DIR__ . '/../config/btxai.php' => config_path('btxai.php'),
    ], 'btxai');
  }

  public function register()
  {
    $this->mergeConfigFrom(
      __DIR__ . '/../config/btxai.php',
      'btxai'
    );
  }
}
