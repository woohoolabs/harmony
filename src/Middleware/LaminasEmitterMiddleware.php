<?php

declare(strict_types=1);

namespace WoohooLabs\Harmony\Middleware;

use Laminas\HttpHandlerRunner\Emitter\EmitterInterface;
use Laminas\HttpHandlerRunner\Emitter\SapiEmitter;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

use function headers_sent;

class LaminasEmitterMiddleware implements MiddlewareInterface
{
    protected readonly EmitterInterface $emitter;

    public function __construct(
        ?EmitterInterface $emitter = null,
        protected readonly bool $checkOutputStart = false
    ) {
        $this->emitter = $emitter ?? new SapiEmitter();
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $response = $handler->handle($request);
        if ($this->checkOutputStart === false || headers_sent() === false) {
            $this->emitter->emit($response);
        }

        return $response;
    }

    public function getEmitter(): EmitterInterface
    {
        return $this->emitter;
    }

    public function isOutputStartChecked(): bool
    {
        return $this->checkOutputStart;
    }
}
