<?php

declare(strict_types=1);

namespace WoohooLabs\Harmony\Tests\Middleware;

use FastRoute\Dispatcher;
use FastRoute\RouteCollector;
use Laminas\Diactoros\Response;
use Laminas\Diactoros\ServerRequest;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use WoohooLabs\Harmony\Examples\Middleware\ExceptionHandlerMiddleware;
use WoohooLabs\Harmony\Exception\FastRouteException;
use WoohooLabs\Harmony\Exception\MethodNotAllowed;
use WoohooLabs\Harmony\Exception\RouteNotFound;
use WoohooLabs\Harmony\Harmony;
use WoohooLabs\Harmony\Middleware\FastRouteMiddleware;
use WoohooLabs\Harmony\Tests\Utils\Controller\DummyController;
use WoohooLabs\Harmony\Tests\Utils\FastRoute\StubDispatcher;
use WoohooLabs\Harmony\Tests\Utils\Psr7\DummyResponse;
use WoohooLabs\Harmony\Tests\Utils\Psr7\DummyServerRequest;

use function FastRoute\simpleDispatcher;

class FastRouteMiddlewareTest extends TestCase
{
    public function testConstruct(): void
    {
        $middleware = new FastRouteMiddleware(new StubDispatcher());

        $fastRoute = $middleware->getFastRoute();

        $this->assertInstanceOf(StubDispatcher::class, $fastRoute);
    }

    public function testGetFastRouteWhenNull(): void
    {
        $middleware = new FastRouteMiddleware();

        $this->expectException(FastRouteException::class);

        $middleware->getFastRoute();
    }

    public function testSetFastRoute(): void
    {
        $middleware = new FastRouteMiddleware(null);

        $middleware->setFastRoute(new StubDispatcher());

        $this->assertInstanceOf(StubDispatcher::class, $middleware->getFastRoute());
    }

    public function testProcessRouteNotFound(): void
    {
        $harmony = $this->createHarmony();
        $middleware = new FastRouteMiddleware(new StubDispatcher([Dispatcher::NOT_FOUND]));

        try {
            $middleware->process(new ServerRequest([], [], "/missing", "GET"), $harmony);
            $this->fail("Expected a missing route.");
        } catch (RouteNotFound $exception) {
            $this->assertSame("/missing", $exception->getRoute());
        }
    }

    public function testProcessMethodNotAllowed(): void
    {
        $harmony = $this->createHarmony();
        $middleware = new FastRouteMiddleware(new StubDispatcher([Dispatcher::METHOD_NOT_ALLOWED, ["GET"]]));

        try {
            $middleware->process(new ServerRequest([], [], "/users", "POST"), $harmony);
            $this->fail("Expected a disallowed method.");
        } catch (MethodNotAllowed $exception) {
            $this->assertSame("POST", $exception->getMethod());
            $this->assertSame(["GET"], $exception->getAllowedMethods());
        }
    }

    public function testExampleDistinguishesMissingRoutesFromDisallowedMethods(): void
    {
        $router = simpleDispatcher(static function (RouteCollector $routes): void {
            $routes->addRoute(["POST", "PUT"], "/users", [DummyController::class, "dummyAction"]);
        });
        $request = new ServerRequest([], [], "/users", "GET");
        $harmony = new Harmony($request, new Response());
        $harmony->addMiddleware(new ExceptionHandlerMiddleware(new Response()));
        $harmony->addMiddleware(new FastRouteMiddleware($router));

        $disallowed = $harmony->run();
        $missing = $harmony->handle(new ServerRequest([], [], "/missing", "GET"));

        self::assertSame(405, $disallowed->getStatusCode());
        self::assertSame("POST, PUT", $disallowed->getHeaderLine("Allow"));
        self::assertSame(404, $missing->getStatusCode());
        self::assertFalse($missing->hasHeader("Allow"));
        self::assertStringNotContainsString("404", (string) $disallowed->getBody());
    }

    public function testProcessWhenNull(): void
    {
        $harmony = $this->createHarmony();
        $middleware = new FastRouteMiddleware();

        $this->expectException(FastRouteException::class);

        $middleware->process($harmony->getRequest(), $harmony);
    }

    public function testProcess(): void
    {
        $middleware = new FastRouteMiddleware(new StubDispatcher([Dispatcher::FOUND, [DummyController::class, "dummyAction"], []]));

        $request = $this->route($middleware);

        $this->assertEquals([DummyController::class, "dummyAction"], $request->getAttribute("__action"));
    }

    public function testCustomActionAttributeIsUsedWhenRouting(): void
    {
        $action = [DummyController::class, "dummyAction"];
        $middleware = new FastRouteMiddleware(new StubDispatcher([Dispatcher::FOUND, $action, []]));
        $middleware->setActionAttributeName("handler");

        $request = $this->route($middleware);

        $this->assertSame("handler", $middleware->getActionAttributeName());
        $this->assertSame($action, $request->getAttribute("handler"));
        $this->assertNull($request->getAttribute("__action"));
    }

    public function testProcessAttributesPassed(): void
    {
        $middleware = new FastRouteMiddleware(new StubDispatcher([Dispatcher::FOUND, ["", ""], ["arg1" => "val1", "arg2" => "val2"]]));

        $request = $this->route($middleware);

        $this->assertEquals("val1", $request->getAttribute("arg1"));
        $this->assertEquals("val2", $request->getAttribute("arg2"));
    }

    private function route(FastRouteMiddleware $middleware): ServerRequestInterface
    {
        $handler = new class implements RequestHandlerInterface {
            public ?ServerRequestInterface $request = null;

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                $this->request = $request;

                return new DummyResponse();
            }
        };
        $middleware->process(new DummyServerRequest(), $handler);

        self::assertNotNull($handler->request);

        return $handler->request;
    }

    private function createHarmony(): Harmony
    {
        return new Harmony(new DummyServerRequest(), new DummyResponse());
    }
}
