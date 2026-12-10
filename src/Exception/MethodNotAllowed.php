<?php

declare(strict_types=1);

namespace WoohooLabs\Harmony\Exception;

use Exception;

class MethodNotAllowed extends Exception
{
    /**
     * @param list<string> $allowedMethods
     */
    public function __construct(
        protected readonly string $method,
        private readonly array $allowedMethods = []
    ) {
        parent::__construct("Method '" . $method . "' is not allowed!");
    }

    public function getMethod(): string
    {
        return $this->method;
    }

    /**
     * @return list<string>
     */
    public function getAllowedMethods(): array
    {
        return $this->allowedMethods;
    }
}
