<?php

declare(strict_types=1);

namespace WoohooLabs\Harmony\Tests\Condition;

use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UriInterface;
use WoohooLabs\Harmony\Condition\PathPrefixCondition;
use WoohooLabs\Harmony\Tests\Utils\Psr7\DummyResponse;

class PathPrefixConditionTest extends TestCase
{
    public function testEvaluateExactPathToTrue(): void
    {
        $request = $this->createRequestWithPath("/api");
        $condition = new PathPrefixCondition(["/api"]);

        $result = $condition->evaluate($request, new DummyResponse());

        $this->assertTrue($result);
    }

    public function testEvaluateSubPathToTrue(): void
    {
        $request = $this->createRequestWithPath("/api/users");
        $condition = new PathPrefixCondition(["/api"]);

        $result = $condition->evaluate($request, new DummyResponse());

        $this->assertTrue($result);
    }

    public function testEvaluateDifferentPathToFalse(): void
    {
        $request = $this->createRequestWithPath("/app");
        $condition = new PathPrefixCondition(["/api"]);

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
