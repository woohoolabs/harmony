<?php

declare(strict_types=1);

namespace WoohooLabs\Harmony\Condition;

use Psr\Http\Message\ServerRequestInterface;

use function in_array;

class ExactPathCondition implements ConditionInterface
{
    /**
     * @param string[] $paths
     */
    public function __construct(
        protected readonly array $paths
    ) {
    }

    public function evaluate(ServerRequestInterface $request): bool
    {
        return in_array($request->getUri()->getPath(), $this->paths, true);
    }
}
