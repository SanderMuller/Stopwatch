<?php declare(strict_types=1);

use SanderMuller\PhpstanPreset\Preset;

return Preset::package()
    ->withExcludePaths([
        'tests/PHPStan/data',
    ])
    ->withParameters([
        'cognitive_complexity' => [
            'class' => 17,
            'function' => 7,
        ],
        'type_perfect' => [
            'no_mixed' => true,
            'null_over_false' => false,
            'no_param_type_removal' => true,
            'no_isset_on_object' => true,
            'no_empty_on_object' => true,
        ],
    ])
    ->build();
