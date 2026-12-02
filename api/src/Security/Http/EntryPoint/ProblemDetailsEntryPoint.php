<?php

declare(strict_types=1);

namespace App\Security\Http\EntryPoint;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;
use Symfony\Component\Security\Http\EntryPoint\Exception\NotAnEntryPointException;

/**
 * Since Symfony 8.2, the access token authenticator answers anonymous requests itself with a
 * "text/plain" 401. Declining to start the authentication makes the firewall throw a 401
 * HttpException instead, which API Platform renders as a Problem Details error like any other.
 */
final readonly class ProblemDetailsEntryPoint implements AuthenticationEntryPointInterface
{
    #[\Override]
    public function start(Request $request, ?AuthenticationException $authException = null): Response
    {
        throw new NotAnEntryPointException();
    }
}
