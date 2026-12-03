<?php

declare(strict_types=1);

use Testtrack\Tests\Api\LooplineApi;
use Testtrack\Testtrack;

return static function (Testtrack $testtrack): void {
    $testtrack->api('loopline', new LooplineApi());
};
