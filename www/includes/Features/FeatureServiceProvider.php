<?php

namespace OpenAustralia\TWFY\Features;

use Illuminate\Support\ServiceProvider;

/**
 * Tells Laravel Pennant which features there are.
 */
class FeatureServiceProvider extends ServiceProvider {

    /**
     * Defines the features.
     */
    public function boot(): void {
        UserFeatures::define();
    }

}
