<?php

declare(strict_types=1);

namespace WoohooLabs\Harmony;

use Closure;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use WoohooLabs\Harmony\Condition\ConditionInterface;

use function array_key_exists;
use function assert;
use function count;

/**
 * @phpstan-type ConditionCallback callable(Harmony, ServerRequestInterface): mixed
 */
class Harmony implements RequestHandlerInterface
{
    protected ServerRequestInterface $request;
    /** @var ResponseInterface|Closure(): ResponseInterface */
    protected ResponseInterface|Closure $response;
    /** @var array<int, array{id: string|null, condition?: ConditionInterface, callback?: ConditionCallback, middleware?: MiddlewareInterface}> */
    protected array $middleware = [];
    protected int $currentMiddleware = -1;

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
        $next->currentMiddleware++;
        $next->response = $this->response instanceof Closure ? ($this->response)() : $this->response;
        $entry = $next->middleware[$next->currentMiddleware] ?? null;

        if ($entry === null) {
            return $next->response;
        }

        if (array_key_exists("condition", $entry)) {
            return $next->executeCondition($entry);
        }

        return $next->executeMiddleware($entry);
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

    /**
     * @param array{id: string|null, condition?: ConditionInterface, callback?: ConditionCallback, middleware?: MiddlewareInterface} $middlewareArray
     */
    protected function executeMiddleware(array $middlewareArray): ResponseInterface
    {
        $middleware = $middlewareArray["middleware"] ?? null;
        assert($middleware !== null);

        return $middleware->process($this->request, $this);
    }

    /**
     * @param array{id: string|null, condition: ConditionInterface, callback?: ConditionCallback, middleware?: MiddlewareInterface} $conditionArray
     */
    protected function executeCondition(array $conditionArray): ResponseInterface
    {
        $condition = $conditionArray["condition"];
        $callable = $conditionArray["callback"] ?? null;
        assert($callable !== null);

        assert($this->response instanceof ResponseInterface);
        if ($condition->evaluate($this->request, $this->response) === false) {
            return $this->handle($this->request);
        }

        //When the Condition evaluates to true: instantiate a new/branched Harmony instance to process the conditional Middleware
        $harmony = new Harmony($this->request, $this->response);
        $callable($harmony, $this->request);

        //Add remaining Middleware of the current Harmony instance to the new/branched Harmony instance and run it
        for ($i = $this->currentMiddleware + 1; $i < count($this->middleware); $i++) {
            $harmony->middleware[] = $this->middleware[$i];
        }

        return $harmony->run();
    }
}
