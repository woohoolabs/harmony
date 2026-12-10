<?php

declare(strict_types=1);

namespace WoohooLabs\Harmony\Tests\Condition;

use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use WoohooLabs\Harmony\Condition\HttpMethodCondition;

class HttpMethodConditionTest extends TestCase
{
    public function testEvaluateTrue(): void
    {
        $request = $this->createRequestWithMethod("POST");
        $condition = new HttpMethodCondition(["POST"]);

        $result = $condition->evaluate($request);

        $this->assertTrue($result);
    }

    public function testEvaluateFalse(): void
    {
        $request = $this->createRequestWithMethod("GET");
        $condition = new HttpMethodCondition(["POST"]);

        $result = $condition->evaluate($request);

        $this->assertFalse($result);
    }

    private function createRequestWithMethod(string $method): ServerRequestInterface
    {
        $request = self::createStub(ServerRequestInterface::class);
        $request->method("getMethod")->willReturn($method);

        return $request;
    }
}
