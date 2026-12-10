<?php

declare(strict_types=1);

namespace WoohooLabs\Harmony;

use Psr\Container\ContainerExceptionInterface;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use WoohooLabs\Harmony\Container\BasicContainer;
use WoohooLabs\Harmony\Exception\DispatcherException;

use function array_is_list;
use function count;
use function is_array;
use function is_callable;
use function is_string;

final readonly class Dispatcher implements RequestHandlerInterface
{
    public function __construct(
        private ResponseFactoryInterface $responseFactory,
        private ContainerInterface $container = new BasicContainer(),
        private string $actionAttributeName = "__action"
    ) {
    }

    /**
     * @throws DispatcherException
     */
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $action = $this->resolveAction($request->getAttribute($this->actionAttributeName));
        $response = $action($request, $this->responseFactory->createResponse());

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
}
