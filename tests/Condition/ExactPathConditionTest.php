<?php

declare(strict_types=1);

namespace WoohooLabs\Harmony\Tests\Condition;

use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UriInterface;
use WoohooLabs\Harmony\Condition\ExactPathCondition;
use WoohooLabs\Harmony\Tests\Utils\Psr7\DummyResponse;

class ExactPathConditionTest extends TestCase
{
    public function testEvaluateToTrue(): void
    {
        $request = $this->createRequestWithPath("/api");
        $condition = new ExactPathCondition(["/api"]);

        $result = $condition->evaluate($request, new DummyResponse());

        $this->assertTrue($result);
    }

    public function testEvaluateToFalse(): void
    {
        $request = $this->createRequestWithPath("/api");
        $condition = new ExactPathCondition(["/not-api"]);

        $result = $condition->evaluate($request, new DummyResponse());

        $this->assertFalse($result);
    }

    private function createRequestWithPath(string $path): ServerRequestInterface
    {
        $uri = $this->createStub(UriInterface::class);
        $uri->method("getPath")->willReturn($path);

        $request = $this->createStub(ServerRequestInterface::class);
        $request->method("getUri")->willReturn($uri);

        return $request;
    }
}
