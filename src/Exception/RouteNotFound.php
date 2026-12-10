<?php

declare(strict_types=1);

namespace WoohooLabs\Harmony\Exception;

use Exception;

class RouteNotFound extends Exception
{
    public function __construct(
        protected readonly string $route
    ) {
        parent::__construct("Route '" . $route . "' can not be found!");
    }

    public function getRoute(): string
    {
        return $this->route;
    }
}
