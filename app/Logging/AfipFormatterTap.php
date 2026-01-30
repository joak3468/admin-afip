<?php

namespace App\Logging;

use Illuminate\Log\Logger as IlluminateLogger;
use Monolog\Formatter\JsonFormatter;
use Monolog\Logger as MonologLogger;

class AfipFormatterTap
{
    public function __invoke($logger): void {
        if ($logger instanceof IlluminateLogger) 
            $logger = $logger->getLogger();
        if (! $logger instanceof MonologLogger) 
            return;

        foreach ($logger->getHandlers() as $h) {
            $h->setFormatter(new JsonFormatter(JsonFormatter::BATCH_MODE_JSON, true));
        }
    }
}
