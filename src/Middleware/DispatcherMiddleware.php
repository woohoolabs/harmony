<?php

declare(strict_types=1);

namespace WoohooLabs\Harmony\Middleware;

use Psr\Container\ContainerExceptionInterface;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use WoohooLabs\Harmony\Container\BasicContainer;
use WoohooLabs\Harmony\Exception\DispatcherException;

use function array_is_list;
use function count;
use function is_array;
use function is_callable;
use function is_string;

class DispatcherMiddleware implements MiddlewareInterface
{
    protected ContainerInterface $container;
    protected string $actionAttributeName;

    public function __construct(?ContainerInterface $container = null, string $actionAttributeName = "__action")
    {
        $this->container = $container ?? new BasicContainer();
        $this->actionAttributeName = $actionAttributeName;
    }

    /**
     * @throws DispatcherException
     */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $action = $this->resolveAction($request->getAttribute($this->actionAttributeName));
        $response = $action($request, $handler->handle($request));

        if (!$response instanceof ResponseInterface) {
            throw new DispatcherException("The dispatched action must return a PSR-7 response.");
        }

        return $response;
    }

    /**
     * @return callable(ServerRequestInterface, ResponseInterface): mixed
     */
    private function resolveAction(mixed $action): callable
    {
        if (is_callable($action)) {
            return $action;
        }

        try {
            if (is_string($action)) {
                $action = $this->container->get($action);
            } elseif (is_array($action) && array_is_list($action) && count($action) === 2 && is_string($action[0]) && is_string($action[1])) {
                $action = [$this->container->get($action[0]), $action[1]];
            }
        } catch (ContainerExceptionInterface $exception) {
            throw new DispatcherException("Could not resolve the action from the container.", 0, $exception);
        }

        if (!is_callable($action)) {
            throw new DispatcherException("The '{$this->actionAttributeName}' request attribute must resolve to a callable action.");
        }

        return $action;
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
