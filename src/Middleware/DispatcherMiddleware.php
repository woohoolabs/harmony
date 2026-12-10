<?php

declare(strict_types=1);

namespace WoohooLabs\Harmony\Middleware;

use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use WoohooLabs\Harmony\Container\BasicContainer;
use WoohooLabs\Harmony\Exception\DispatcherException;
use WoohooLabs\Harmony\Harmony;

/**
 * @deprecated since 9.0.0 Pass a Dispatcher to the Harmony constructor instead.
 */
class DispatcherMiddleware implements MiddlewareInterface
{
    protected readonly ContainerInterface $container;

    public function __construct(
        ?ContainerInterface $container = null,
        protected readonly string $actionAttributeName = "__action"
    ) {
        $this->container = $container ?? new BasicContainer();
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if (!$handler instanceof Harmony) {
            throw new DispatcherException("Use Dispatcher as the terminal request handler outside Harmony.");
        }

        return $handler->withDispatcher($this->container, $this->actionAttributeName)->handle($request);
    }

    public function getContainer(): ContainerInterface
    {
        return $this->container;
    }

    public function getActionAttributeName(): string
    {
        return $this->actionAttributeName;
    }
}
