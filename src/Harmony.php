<?php

declare(strict_types=1);

namespace WoohooLabs\Harmony;

use Closure;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use WoohooLabs\Harmony\Condition\ConditionInterface;

use function array_pop;

/**
 * @phpstan-type ConditionCallback callable(Harmony, ServerRequestInterface): mixed
 * @phpstan-type Entry array{id: string|null, middleware: MiddlewareInterface}|array{id: null, condition: ConditionInterface, callback: ConditionCallback}
 */
class Harmony implements RequestHandlerInterface
{
    protected ServerRequestInterface $request;
    /** @var ResponseInterface|Closure(): ResponseInterface */
    protected ResponseInterface|Closure $response;
    /** @var list<Entry> */
    protected array $middleware = [];
    protected int $currentMiddleware = 0;
    /** @var list<array{list<Entry>, int}> */
    private array $parents = [];
    /** @var RequestHandlerInterface|Closure(ResponseInterface): RequestHandlerInterface|null */
    private RequestHandlerInterface|Closure|null $requestHandler = null;

    /**
     * @param ResponseInterface|Closure(): ResponseInterface $response Provide a factory for a fresh response body per request.
     */
    public function __construct(ServerRequestInterface $request, ResponseInterface|Closure $response)
    {
        $this->request = $request;
        $this->response = $response;
    }

    public function run(): ResponseInterface
    {
        return $this->handle($this->request);
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        // Each continuation owns its position, including when middleware retries a request.
        $next = clone $this;
        $next->request = $request;
        $response = $this->response instanceof Closure ? ($this->response)() : $this->response;
        $next->response = $response;

        while (true) {
            $entry = $next->middleware[$next->currentMiddleware] ?? null;
            if ($entry === null) {
                if ($next->parents === []) {
                    $handler = $next->requestHandler;
                    if ($handler instanceof Closure) {
                        $handler = $handler($response);
                    }

                    return $handler?->handle($request) ?? $response;
                }

                [$next->middleware, $next->currentMiddleware] = array_pop($next->parents);
                continue;
            }

            $next->currentMiddleware++;
            if (isset($entry["middleware"])) {
                return $entry["middleware"]->process($request, $next);
            }

            if ($entry["condition"]->evaluate($request, $response)) {
                // Resume the parent at its next entry only if the branch delegates.
                $next->parents[] = [$next->middleware, $next->currentMiddleware];
                $next->middleware = [];
                $next->currentMiddleware = 0;
                $entry["callback"]($next, $request);
            }
        }
    }

    /**
     * @param RequestHandlerInterface|Closure(ResponseInterface): RequestHandlerInterface $handler
     */
    public function setRequestHandler(RequestHandlerInterface|Closure $handler): Harmony
    {
        $this->requestHandler = $handler;

        return $this;
    }

    public function getRequest(): ServerRequestInterface
    {
        return $this->request;
    }

    public function getMiddleware(string $id): ?MiddlewareInterface
    {
        $position = $this->findMiddleware($id);
        if ($position === null) {
            return null;
        }

        return $this->middleware[$position]["middleware"] ?? null;
    }

    public function addMiddleware(MiddlewareInterface $middleware, ?string $id = null): Harmony
    {
        $this->middleware[] = [
            "id" => $id,
            "middleware" => $middleware,
        ];

        return $this;
    }

    /**
     * @param ConditionCallback $callableOnSuccess
     */
    public function addCondition(ConditionInterface $condition, callable $callableOnSuccess): Harmony
    {
        $this->middleware[] = [
            "id" => null,
            "condition" => $condition,
            "callback" => $callableOnSuccess,
        ];

        return $this;
    }

    protected function findMiddleware(string $id): ?int
    {
        foreach ($this->middleware as $k => $middleware) {
            if ($middleware["id"] === $id) {
                return $k;
            }
        }

        return null;
    }
}
