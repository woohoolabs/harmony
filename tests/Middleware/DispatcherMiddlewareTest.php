<?php

declare(strict_types=1);

namespace WoohooLabs\Harmony\Tests\Middleware;

use Laminas\Diactoros\ResponseFactory;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use stdClass;
use WoohooLabs\Harmony\Container\BasicContainer;
use WoohooLabs\Harmony\Container\BasicContainerNotFoundException;
use WoohooLabs\Harmony\Dispatcher;
use WoohooLabs\Harmony\Exception\DispatcherException;
use WoohooLabs\Harmony\Harmony;
use WoohooLabs\Harmony\Middleware\DispatcherMiddleware;
use WoohooLabs\Harmony\Tests\Utils\Condition\StubCondition;
use WoohooLabs\Harmony\Tests\Utils\Controller\ExceptionController;
use WoohooLabs\Harmony\Tests\Utils\Controller\InvokableExceptionController;
use WoohooLabs\Harmony\Tests\Utils\Exception\TestException;
use WoohooLabs\Harmony\Tests\Utils\Middleware\ExceptionMiddleware;
use WoohooLabs\Harmony\Tests\Utils\Psr7\DummyResponse;
use WoohooLabs\Harmony\Tests\Utils\Psr7\DummyServerRequest;

class DispatcherMiddlewareTest extends TestCase
{
    public function testReturnResponse(): void
    {
        $request = $this->createRequestWithAction(
            static function (ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
                return $response->withStatus(404);
            }
        );
        $harmony = (new Harmony(new ResponseFactory()))->withMiddleware(new DispatcherMiddleware());

        $response = $harmony->handle($request);

        $this->assertSame(404, $response->getStatusCode());
    }

    public function testCallNextMiddleware(): void
    {
        $request = $this->createRequestWithAction(
            static function (ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
                return $response;
            }
        );
        $harmony = (new Harmony(new ResponseFactory()))->withMiddleware(new ExceptionMiddleware("next"), "exception");
        $middleware = new DispatcherMiddleware();

        $this->expectException(TestException::class);

        $middleware->process($request, $harmony);
    }

    #[TestWith([200])]
    #[TestWith([302])]
    #[TestWith([401])]
    public function testEarlyResponsePreventsDispatchRegardlessOfStatus(int $status): void
    {
        $request = $this->createRequestWithAction(static function (): never {
            self::fail("A short-circuited request must not execute its action.");
        });
        $harmony = (new Harmony(new ResponseFactory()))->withMiddleware(new DispatcherMiddleware());
        $harmony = $harmony->withMiddleware(new class ($status) implements MiddlewareInterface {
            public function __construct(
                private readonly int $status
            ) {
            }

            public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
            {
                return (new DummyResponse())->withStatus($this->status);
            }
        });

        $this->assertSame($status, $harmony->handle($request)->getStatusCode());
    }

    public function testTerminalHandlerReceivesTheRequestAfterAllMiddleware(): void
    {
        $request = new DummyServerRequest();
        $harmony = new Harmony(new Dispatcher(new ResponseFactory(), actionAttributeName: "route"));
        $harmony = $harmony->withMiddleware(new class implements MiddlewareInterface {
            public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
            {
                $action = static fn (ServerRequestInterface $request, ResponseInterface $response): ResponseInterface => $response->withStatus(201);

                return $handler->handle($request->withAttribute("route", $action));
            }
        });

        $this->assertSame(201, $harmony->handle($request)->getStatusCode());
    }

    public function testAdapterDispatchesOnlyInsideAMatchingBranch(): void
    {
        $request = $this->createRequestWithAction(
            static fn (ServerRequestInterface $request, ResponseInterface $response): ResponseInterface => $response->withStatus(201)
        );
        $base = new Harmony(new ResponseFactory());
        $pipeline = $base->withCondition(
            new StubCondition(true),
            static fn (Harmony $branch): Harmony => $branch->withMiddleware(new DispatcherMiddleware())
        );

        self::assertSame(201, $pipeline->handle($request)->getStatusCode());
        self::assertSame(200, $base->handle($request)->getStatusCode());
    }

    public function testAdapterCannotOverrideAnExplicitHandler(): void
    {
        $pipeline = (new Harmony(new Dispatcher(new ResponseFactory())))->withMiddleware(new DispatcherMiddleware());

        $this->expectException(DispatcherException::class);
        $this->expectExceptionMessage("cannot replace an explicit request handler");

        $pipeline->handle(new DummyServerRequest());
    }

    public function testExceptionWhenNoAction(): void
    {
        $this->expectException(DispatcherException::class);
        $this->expectExceptionMessage("must resolve to a callable action");

        (new Dispatcher(new ResponseFactory()))->handle(new DummyServerRequest());
    }

    public function testAdapterRequiresAHarmonyPipeline(): void
    {
        $middleware = new DispatcherMiddleware();

        $this->expectException(DispatcherException::class);

        $middleware->process(
            new DummyServerRequest(),
            new class implements RequestHandlerInterface {
                public function handle(ServerRequestInterface $request): ResponseInterface
                {
                    return new DummyResponse();
                }
            }
        );
    }

    #[TestWith([123])]
    #[TestWith([stdClass::class])]
    #[TestWith([[]])]
    #[TestWith([[ExceptionController::class]])]
    #[TestWith([[1 => "dummyAction", 2 => ExceptionController::class]])]
    #[TestWith([[ExceptionController::class, "dummyAction", "extra"]])]
    #[TestWith([[ExceptionController::class, "unknown"]])]
    #[TestWith([[ExceptionController::class, 42]])]
    public function testInvalidActionThrowsDispatcherException(mixed $action): void
    {
        $request = (new DummyServerRequest())->withAttribute("__action", $action);
        $this->expectException(DispatcherException::class);
        $this->expectExceptionMessage("must resolve to a callable action");

        (new DispatcherMiddleware())->process($request, new Harmony(new ResponseFactory()));
    }

    public function testMissingControllerPreservesContainerException(): void
    {
        $request = (new DummyServerRequest())->withAttribute("__action", ["missing", "action"]);

        try {
            (new DispatcherMiddleware())->process($request, new Harmony(new ResponseFactory()));
            self::fail("Expected a dispatcher exception.");
        } catch (DispatcherException $exception) {
            self::assertInstanceOf(BasicContainerNotFoundException::class, $exception->getPrevious());
        }
    }

    public function testExceptionWhenActionDoesNotReturnAResponse(): void
    {
        $request = (new DummyServerRequest())->withAttribute("__action", static fn (): string => "invalid response");
        $middleware = new DispatcherMiddleware();

        $this->expectException(DispatcherException::class);
        $this->expectExceptionMessage("The dispatched action must return a PSR-7 response.");

        $middleware->process($request, new Harmony(new ResponseFactory()));
    }

    public function testDispatchArrayCallable(): void
    {
        $request = new DummyServerRequest();
        $request = $request->withAttribute("__action", [ExceptionController::class, "dummyAction"]);
        $middleware = new DispatcherMiddleware();

        $this->expectException(TestException::class);

        $middleware->process($request, new Harmony(new ResponseFactory()));
    }

    public function testDispatchAnonymousFunction(): void
    {
        $request = new DummyServerRequest();
        $callable = static function (): ResponseInterface {
            throw new TestException();
        };
        $request = $request->withAttribute("__action", $callable);
        $middleware = new DispatcherMiddleware();

        $this->expectException(TestException::class);

        $middleware->process($request, new Harmony(new ResponseFactory()));
    }

    public function testDispatchInvokableClass(): void
    {
        $request = new DummyServerRequest();
        $request = $request->withAttribute("__action", InvokableExceptionController::class);
        $middleware = new DispatcherMiddleware();

        $this->expectException(TestException::class);

        $middleware->process($request, new Harmony(new ResponseFactory()));
    }

    public function testGetContainer(): void
    {
        $middleware = new DispatcherMiddleware(new BasicContainer());

        $container = $middleware->getContainer();

        $this->assertInstanceOf(BasicContainer::class, $container);
    }

    public function testGetDefaultHandlerAttribute(): void
    {
        $middleware = new DispatcherMiddleware();

        $attributeName = $middleware->getActionAttributeName();

        $this->assertSame("__action", $attributeName);
    }

    public function testGetHandlerAttribute(): void
    {
        $middleware = new DispatcherMiddleware(actionAttributeName: "action");

        $this->assertSame("action", $middleware->getActionAttributeName());
    }

    /**
     * @param callable(ServerRequestInterface, ResponseInterface): ResponseInterface $callable
     */
    private function createRequestWithAction(callable $callable): ServerRequestInterface
    {
        return (new DummyServerRequest())->withAttribute("__action", $callable);
    }
}
