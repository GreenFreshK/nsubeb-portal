<?php

namespace App;

use Symfony\Component\HttpKernel\Exception\HttpException;

// Thrown by Impersonation::guard(). The audit row is written by ImpersonationGate after the response is built,
// so it survives the rollback of any transaction the blocked action was running inside.
class ImpersonationBlocked extends HttpException
{
    public function __construct(public string $action)
    {
        parent::__construct(403, 'This action is not allowed while impersonating. Return to your own account first.');
    }
}
