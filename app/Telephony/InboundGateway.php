<?php

namespace App\Telephony;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

interface InboundGateway
{
    public function reference(Request $request): string;

    public function answer(?string $operator): Response;
}
