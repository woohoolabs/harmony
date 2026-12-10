<?php

declare(strict_types=1);

namespace WoohooLabs\Harmony\Tests;

use Laminas\Diactoros\Response;
use Laminas\Diactoros\ResponseFactory;
use Laminas\Diactoros\ServerRequest;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use WoohooLabs\Harmony\Condition\HttpMethodCondition;
use WoohooLabs\Harmony\Dispatcher;
use WoohooLabs\Harmony\Harmony;
use WoohooLabs\Harmony\Tests\Utils\Condition\StubCondition;
use WoohooLabs\Harmony\Tests\Utils\Middleware\ExceptionMiddleware;
use WoohooLabs\Harmony\Tests\Utils\Middleware\FakeMiddleware;
use WoohooLabs\Harmony\Tests\Utils\Middleware\HeaderMiddleware;
use WoohooLabs\Harmony\Tests\Utils\Middleware\InternalServerErrorMiddleware;
use WoohooLabs\Harmony\Tests\Utils\Middleware\SpyMiddleware;
use WoohooLabs\Harmony\Tests\Utils\Psr7\DummyResponse;
use WoohooLabs\Harmony\Tests\Utils\Psr7\DummyServerRequest;

class HarmonyTest extends TestCase
{
    public function testRegistrationLeavesTheOriginalPipelineUnchanged(): void
    {
        $base = new Harmony(new ResponseFactory());
        $middleware = new HeaderMiddleware("X-Test", "yes");
        $pipeline = $base->withMiddleware($middleware, "test");
        $conditional = $pipeline->withCondition(
            new StubCondition(true),
            static fn (Harmony $branch): Harmony => $branch->withMiddleware(new InternalServerErrorMiddleware(new Response()))
        );
        $request = new ServerRequest();

        self::assertNull($base->getMiddleware("test"));
        self::assertSame($middleware, $pipeline->getMiddleware("test"));
        self::assertFalse($base->handle($request)->hasHeader("X-Test"));
        self::assertSame(200, $pipeline->handle($request)->getStatusCode());
        self::assertSame(500, $conditional->handle($request)->getStatusCode());
        self::assertSame("yes", $conditional->handle($request)->getHeaderLine("X-Test"));
    }

    public function testRetryReplaysTheTailAndCreatesAFreshResponse(): void
    {
        $request = (new ServerRequest())->withAttribute(
            "__action",
            static function (ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
                $response->getBody()->write($request->getMethod());

                return $response;
            }
        );
        $retry = new class implements MiddlewareInterface {
            public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
            {
                $first = $handler->handle($request->withMethod("GET"));
                $second = $handler->handle($request->withMethod("POST"));

                return $second->withHeader("X-First", (string) $first->getBody());
            }
        };
        $pipeline = (new Harmony(new Dispatcher(new ResponseFactory())))
            ->withMiddleware($retry)
            ->withMiddleware(new HeaderMiddleware("X-Tail", "yes"));

        $response = $pipeline->handle($request);

        self::assertSame("GET", $response->getHeaderLine("X-First"));
        self::assertSame("POST", (string) $response->getBody());
        self::assertSame("yes", $response->getHeaderLine("X-Tail"));
    }

    public function testEarlyResponseDoesNotCreateADispatchResponse(): void
    {
        $factory = $this->createMock(ResponseFactoryInterface::class);
        $factory->expects($this->never())->method("createResponse");
        $pipeline = (new Harmony(new Dispatcher($factory)))
            ->withMiddleware(new InternalServerErrorMiddleware(new Response()));

        self::assertSame(500, $pipeline->handle(new ServerRequest())->getStatusCode());
    }

    public function testRepeatedRequestsStartWithTheFirstMiddleware(): void
    {
        $original = new ServerRequest([], [], "/", "GET");
        $harmony = new Harmony(new ResponseFactory());
        $harmony = $harmony->withCondition(
            new HttpMethodCondition(["GET"]),
            static fn (Harmony $branch): Harmony => $branch->withMiddleware(new InternalServerErrorMiddleware(new Response()))
        );

        $this->assertSame(500, $harmony->handle($original)->getStatusCode());
        $this->assertSame(200, $harmony->handle($original->withMethod("POST"))->getStatusCode());
        $this->assertSame(500, $harmony->handle($original)->getStatusCode());
    }

    public function testResponseFactoryIsolatesMutableBodiesAcrossRequests(): void
    {
        $request = new ServerRequest();
        $harmony = new Harmony(new ResponseFactory());
        $harmony = $harmony->withMiddleware(new class implements MiddlewareInterface {
            public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
            {
                $response = $handler->handle($request);
                $response->getBody()->write($request->getMethod());

                return $response;
            }
        });

        $first = $harmony->handle($request->withMethod("GET"));
        $second = $harmony->handle($request->withMethod("POST"));

        $this->assertSame("GET", (string) $first->getBody());
        $this->assertSame("POST", (string) $second->getBody());
    }

    public function testRunAllMiddleware(): void
    {
        $harmony = $this->createHarmony()
            ->withMiddleware(new HeaderMiddleware("dummy", "dummy"))
            ->withMiddleware(new FakeMiddleware())
            ->withMiddleware(new InternalServerErrorMiddleware(new DummyResponse()));

        $response = $harmony->handle(new DummyServerRequest());

        $this->assertEquals(["dummy"], $response->getHeader("dummy"));
        $this->assertSame(500, $response->getStatusCode());
    }

    public function testReturnAfterSecondMiddleware(): void
    {
        $harmony = $this->createHarmony()
            ->withMiddleware(new FakeMiddleware())
            ->withMiddleware(new InternalServerErrorMiddleware(new DummyResponse()))
            ->withMiddleware(new ExceptionMiddleware());

        $response = $harmony->handle(new DummyServerRequest());

        $this->assertSame(500, $response->getStatusCode());
    }

    public function testReturnResponseWhenConditionIsInvolved(): void
    {
        $harmony = $this->createHarmony()->withMiddleware(new FakeMiddleware());
        $harmony = $harmony->withCondition(
            new StubCondition(true),
            static fn (Harmony $harmony): Harmony => $harmony->withMiddleware(new InternalServerErrorMiddleware(new DummyResponse()))
        );
        $middlewareSecond = new SpyMiddleware();
        $harmony = $harmony->withMiddleware($middlewareSecond);

        $harmony->handle(new DummyServerRequest());

        $this->assertFalse($middlewareSecond->isInvoked());
    }

    public function testReturnResponseWhenMultipleConditionsAreInvolved(): void
    {
        $harmony = $this->createHarmony()->withMiddleware(new FakeMiddleware());
        $middlewareFirst = new SpyMiddleware();
        $harmony = $harmony->withMiddleware($middlewareFirst);

        $middlewareSecond = new SpyMiddleware();
        $harmony = $harmony->withCondition(
            new StubCondition(true),
            static fn (Harmony $harmony): Harmony => $harmony->withMiddleware($middlewareSecond)
        );

        $harmony = $harmony->withCondition(
            new StubCondition(true),
            static fn (Harmony $harmony): Harmony => $harmony->withMiddleware(new InternalServerErrorMiddleware(new DummyResponse()))
        );

        $middlewareThird = new SpyMiddleware();
        $harmony = $harmony->withMiddleware($middlewareThird);

        $harmony->handle(new DummyServerRequest());

        $this->assertTrue($middlewareFirst->isInvoked());
        $this->assertTrue($middlewareSecond->isInvoked());
        $this->assertFalse($middlewareThird->isInvoked());
    }

    public function testEmptyPipelineReturnsTheFactoryResponse(): void
    {
        $response = new Response("php://temp", 202);
        $factory = $this->createMock(ResponseFactoryInterface::class);
        $factory->expects($this->once())->method("createResponse")->willReturn($response);

        self::assertSame($response, (new Harmony($factory))->handle(new ServerRequest()));
    }

    public function testCustomTerminalHandlerReceivesTheCurrentRequest(): void
    {
        $request = new ServerRequest();
        $response = new Response();
        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects($this->once())->method("handle")->with($request)->willReturn($response);
        $pipeline = (new Harmony($handler))->withMiddleware(new FakeMiddleware());

        self::assertSame($response, $pipeline->handle($request));
    }

    public function testGetMiddlewareById(): void
    {
        $harmony = $this->createHarmony()
            ->withMiddleware(new FakeMiddleware("dummy1"), "dummy1")
            ->withMiddleware(new FakeMiddleware("dummy2"), "dummy2")
            ->withMiddleware(new FakeMiddleware("dummy3"), "dummy3");

        $middleware1 = $harmony->getMiddleware("dummy1");
        $middleware2 = $harmony->getMiddleware("dummy2");
        $middleware3 = $harmony->getMiddleware("dummy3");

        $this->assertInstanceOf(FakeMiddleware::class, $middleware1);
        $this->assertInstanceOf(FakeMiddleware::class, $middleware2);
        $this->assertInstanceOf(FakeMiddleware::class, $middleware3);
    }

    public function testRunMiddlewareAfterConditionalMiddleware(): void
    {
        $middlewareCond = new SpyMiddleware();
        $middlewareSecond = new SpyMiddleware();

        $harmony = $this->createHarmony();
        $harmony = $harmony->withCondition(
            new StubCondition(true),
            static fn (Harmony $branch): Harmony => $branch->withMiddleware($middlewareCond)
        );
        $harmony = $harmony->withMiddleware($middlewareSecond);

        $harmony->handle(new DummyServerRequest());

        $this->assertTrue($middlewareCond->isInvoked());
        $this->assertTrue($middlewareSecond->isInvoked());
    }

    public function testRunMiddlewareAfterConditionalMiddlewareWhenFalse(): void
    {
        $conditionalMiddleware = new SpyMiddleware();
        $middleware = new SpyMiddleware();

        $harmony = $this->createHarmony();
        $harmony = $harmony->withCondition(
            new StubCondition(false),
            static fn (Harmony $branch): Harmony => $branch->withMiddleware($conditionalMiddleware)
        );
        $harmony = $harmony->withMiddleware($middleware);

        $harmony->handle(new DummyServerRequest());

        $this->assertFalse($conditionalMiddleware->isInvoked());
        $this->assertTrue($middleware->isInvoked());
    }

    #[TestWith([true, true])]
    #[TestWith([true, false])]
    #[TestWith([false, true])]
    #[TestWith([false, false])]
    public function testNestedBranchesResumeTheParentPipeline(bool $outerMatches, bool $innerMatches): void
    {
        $before = new SpyMiddleware();
        $inner = new SpyMiddleware();
        $after = new SpyMiddleware();
        $parent = new SpyMiddleware();

        $harmony = $this->createHarmony()
            ->withCondition(
                new StubCondition($outerMatches),
                static fn (Harmony $branch): Harmony => $branch
                    ->withMiddleware($before)
                    ->withCondition(
                        new StubCondition($innerMatches),
                        static fn (Harmony $nested): Harmony => $nested->withMiddleware($inner)
                    )
                    ->withMiddleware($after)
            )
            ->withMiddleware($parent);

        $harmony->handle(new DummyServerRequest());

        self::assertSame($outerMatches, $before->isInvoked());
        self::assertSame($outerMatches && $innerMatches, $inner->isInvoked());
        self::assertSame($outerMatches, $after->isInvoked());
        self::assertTrue($parent->isInvoked());
    }

    public function testNestedBranchesResumeWithTheUpdatedRequest(): void
    {
        $request = new ServerRequest([], [], "/", "GET");
        $harmony = new Harmony(new ResponseFactory());
        $harmony = $harmony->withCondition(new StubCondition(true), static function (Harmony $branch): Harmony {
            $branch = $branch->withCondition(new StubCondition(true), static function (Harmony $nested): Harmony {
                return $nested->withMiddleware(new class implements MiddlewareInterface {
                    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
                    {
                        return $handler->handle($request->withMethod("POST"));
                    }
                });
            });
            return $branch->withMiddleware(new HeaderMiddleware("X-Branch", "yes"));
        });
        $harmony = $harmony->withCondition(new HttpMethodCondition(["POST"]), static function (Harmony $branch, ServerRequestInterface $request): Harmony {
            return $branch->withMiddleware(new HeaderMiddleware("X-Method", $request->getMethod()));
        });
        $harmony = $harmony->withMiddleware(new HeaderMiddleware("X-Parent", "yes"));

        $response = $harmony->handle($request);

        $this->assertSame("yes", $response->getHeaderLine("X-Branch"));
        $this->assertSame("POST", $response->getHeaderLine("X-Method"));
        $this->assertSame("yes", $response->getHeaderLine("X-Parent"));
    }

    public function testGetNonExistentMiddleware(): void
    {
        $harmony = $this->createHarmony();

        $middleware = $harmony->getMiddleware("dummy");

        $this->assertNull($middleware);
    }

    public function testGetExistentMiddleware(): void
    {
        $middleware = new FakeMiddleware();
        $harmony = $this->createHarmony()->withMiddleware($middleware, "dummy");

        $returnedMiddleware = $harmony->getMiddleware("dummy");

        $this->assertEquals($middleware, $returnedMiddleware);
    }

    public function testInvokeMiddlewareConditionally(): void
    {
        $middleware = new SpyMiddleware();
        $harmony = $this->createHarmony();
        $harmony = $harmony->withCondition(
            new StubCondition(true),
            static fn (Harmony $branch): Harmony => $branch->withMiddleware($middleware)
        );

        $harmony->handle(new DummyServerRequest());

        $this->assertTrue($middleware->isInvoked());
    }

    public function testDoNotInvokeMiddlewareWhenConditionIsFalse(): void
    {
        $middleware = new SpyMiddleware();
        $harmony = $this->createHarmony();
        $harmony = $harmony->withCondition(
            new StubCondition(false),
            static fn (Harmony $branch): Harmony => $branch->withMiddleware($middleware)
        );

        $harmony->handle(new DummyServerRequest());

        $this->assertFalse($middleware->isInvoked());
    }

    protected function createHarmony(): Harmony
    {
        return new Harmony(new ResponseFactory());
    }
}
