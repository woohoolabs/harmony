<?php

declare(strict_types=1);

namespace WoohooLabs\Harmony;

use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use WoohooLabs\Harmony\Condition\ConditionInterface;
use WoohooLabs\Harmony\Exception\DispatcherException;

/**
 * @phpstan-type ConditionCallback callable(Harmony, ServerRequestInterface): Harmony
 * @phpstan-type Entry array{id: string|null, middleware: MiddlewareInterface}|array{condition: ConditionInterface, callback: ConditionCallback}
 */
final class Harmony implements RequestHandlerInterface
{
    /** @var list<Entry> */
    private array $middleware = [];
    private int $position = 0;

    public function __construct(
        private RequestHandlerInterface|ResponseFactoryInterface $requestHandler
    ) {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        // Give each downstream handler its own position, even when middleware retries a request.
        $next = clone $this;
        while (isset($next->middleware[$next->position])) {
            $entry = $next->middleware[$next->position++];
            if (isset($entry["middleware"])) {
                return $entry["middleware"]->process($request, $next);
            }

            if ($entry["condition"]->evaluate($request)) {
                // Delegating from the branch resumes this pipeline with the updated request.
                $branch = $entry["callback"](new self($next), $request);

                return $branch->handle($request);
            }
        }

        return $this->requestHandler instanceof RequestHandlerInterface
            ? $this->requestHandler->handle($request)
            : $this->requestHandler->createResponse();
    }

    public function getMiddleware(string $id): ?MiddlewareInterface
    {
        foreach ($this->middleware as $entry) {
            if (isset($entry["middleware"]) && $entry["id"] === $id) {
                return $entry["middleware"];
            }
        }

        return null;
    }

    public function withMiddleware(MiddlewareInterface $middleware, ?string $id = null): self
    {
        $pipeline = clone $this;
        $pipeline->middleware[] = ["id" => $id, "middleware" => $middleware];

        return $pipeline;
    }

    /**
     * @param ConditionCallback $callableOnSuccess
     */
    public function withCondition(ConditionInterface $condition, callable $callableOnSuccess): self
    {
        $pipeline = clone $this;
        $pipeline->middleware[] = ["condition" => $condition, "callback" => $callableOnSuccess];

        return $pipeline;
    }

    /**
     * @internal Used only by the deprecated DispatcherMiddleware adapter.
     */
    public function withDispatcher(ContainerInterface $container, string $actionAttributeName): self
    {
        $pipeline = clone $this;
        if ($this->requestHandler instanceof self) {
            $pipeline->requestHandler = $this->requestHandler->withDispatcher($container, $actionAttributeName);
        } elseif ($this->requestHandler instanceof ResponseFactoryInterface) {
            $pipeline->requestHandler = new Dispatcher($this->requestHandler, $container, $actionAttributeName);
        } else {
            throw new DispatcherException("DispatcherMiddleware cannot replace an explicit request handler.");
        }

        return $pipeline;
    }
}
