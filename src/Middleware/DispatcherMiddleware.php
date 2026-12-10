<?php

declare(strict_types=1);

namespace WoohooLabs\Harmony\Middleware;

use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use WoohooLabs\Harmony\Container\BasicContainer;
use WoohooLabs\Harmony\Dispatcher;
use WoohooLabs\Harmony\Exception\DispatcherException;
use WoohooLabs\Harmony\Harmony;

/**
 * Compatibility adapter for Harmony pipelines. Use Dispatcher as the terminal PSR-15 handler in new applications.
 */
class DispatcherMiddleware implements MiddlewareInterface
{
    protected ContainerInterface $container;
    protected string $actionAttributeName;

    public function __construct(?ContainerInterface $container = null, string $actionAttributeName = "__action")
    {
        $this->container = $container ?? new BasicContainer();
        $this->actionAttributeName = $actionAttributeName;
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if (!$handler instanceof Harmony) {
            throw new DispatcherException("Use Dispatcher as the terminal request handler outside Harmony.");
        }

        // Dispatch only if all remaining middleware delegate to the terminal handler.
        $pipeline = clone $handler;

        return $pipeline->setRequestHandler(
            fn (ResponseInterface $response): Dispatcher => new Dispatcher($response, $this->container, $this->actionAttributeName)
        )->handle($request);
    }

    public function getContainer(): ContainerInterface
    {
        return $this->container;
    }

    public function setContainer(ContainerInterface $container): void
    {
        $this->container = $container;
    }

    public function getActionAttributeName(): string
    {
        return $this->actionAttributeName;
    }

    public function setActionAttributeName(string $actionAttributeName): void
    {
        $this->actionAttributeName = $actionAttributeName;
    }
}
