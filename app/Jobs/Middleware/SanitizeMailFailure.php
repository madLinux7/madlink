<?php

declare(strict_types=1);

namespace App\Jobs\Middleware;

use Closure;
use RuntimeException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class SanitizeMailFailure
{
    public function handle(object $job, Closure $next): mixed
    {
        try {
            return $next($job);
        } catch (TransportExceptionInterface) {
            throw new RuntimeException('Transactional mail delivery failed.');
        }
    }
}
