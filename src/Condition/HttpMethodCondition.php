<?php

declare(strict_types=1);

namespace WoohooLabs\Harmony\Condition;

use Psr\Http\Message\ServerRequestInterface;

use function in_array;

class HttpMethodCondition implements ConditionInterface
{
    /**
     * @param string[] $methods
     */
    public function __construct(
        protected readonly array $methods
    ) {
    }

    public function evaluate(ServerRequestInterface $request): bool
    {
        return in_array($request->getMethod(), $this->methods, true);
    }
}
