<?php

declare(strict_types=1);

namespace WoohooLabs\Harmony\Tests\Utils\Condition;

use Psr\Http\Message\ServerRequestInterface;
use WoohooLabs\Harmony\Condition\ConditionInterface;

class StubCondition implements ConditionInterface
{
    protected bool $result;

    public function __construct(bool $result)
    {
        $this->result = $result;
    }

    public function evaluate(ServerRequestInterface $request): bool
    {
        return $this->result;
    }
}
