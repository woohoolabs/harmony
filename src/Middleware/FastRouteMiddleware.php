<?php

declare(strict_types=1);

namespace WoohooLabs\Harmony\Middleware;

use FastRoute\Dispatcher;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use WoohooLabs\Harmony\Exception\MethodNotAllowed;
use WoohooLabs\Harmony\Exception\RouteNotFound;

class FastRouteMiddleware implements MiddlewareInterface
{
    public function __construct(
        protected readonly Dispatcher $fastRoute,
        protected readonly string $actionAttributeName = "__action"
    ) {
    }

    /**
     * @throws MethodNotAllowed
     * @throws RouteNotFound
     */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $request = $this->routeRequest($request);

        return $handler->handle($request);
    }

    public function getFastRoute(): Dispatcher
    {
        return $this->fastRoute;
    }

    public function getActionAttributeName(): string
    {
        return $this->actionAttributeName;
    }

    protected function routeRequest(ServerRequestInterface $request): ServerRequestInterface
    {
        /**
         * @var array{Dispatcher::NOT_FOUND}|array{Dispatcher::METHOD_NOT_ALLOWED, list<string>}|array{Dispatcher::FOUND, mixed, array<string, string>} $route
         */
        $route = $this->fastRoute->dispatch($request->getMethod(), $request->getUri()->getPath());

        if ($route[0] === Dispatcher::NOT_FOUND) {
            throw new RouteNotFound($request->getUri()->getPath());
        }

        if ($route[0] === Dispatcher::METHOD_NOT_ALLOWED) {
            throw new MethodNotAllowed($request->getMethod(), $route[1]);
        }

        foreach ($route[2] as $name => $value) {
            $request = $request->withAttribute($name, $value);
        }
        $request = $request->withAttribute($this->actionAttributeName, $route[1]);

        return $request;
    }
}
