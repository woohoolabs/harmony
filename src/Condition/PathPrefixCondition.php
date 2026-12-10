<?php

declare(strict_types=1);

namespace WoohooLabs\Harmony\Condition;

use Psr\Http\Message\ServerRequestInterface;

use function str_starts_with;

class PathPrefixCondition implements ConditionInterface
{
    /**
     * @param string[] $pathPrefixes
     */
    public function __construct(
        protected readonly array $pathPrefixes
    ) {
    }

    public function evaluate(ServerRequestInterface $request): bool
    {
        foreach ($this->pathPrefixes as $pathPrefix) {
            if (str_starts_with($request->getUri()->getPath(), $pathPrefix)) {
                return true;
            }
        }

        return false;
    }
}
