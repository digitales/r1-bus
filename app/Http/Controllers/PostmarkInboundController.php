<?php

namespace App\Http\Controllers;

use App\Postmark\InboundMessage;
use App\School\InboundDelivery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Where Postmark posts an email. It tries again after any answer but 200 and
 * 403, and an email that is here already is not read twice.
 */
class PostmarkInboundController extends Controller
{
    public function __invoke(Request $request, InboundDelivery $delivery): JsonResponse
    {
        $secret = (string) config('school.postmark_secret');

        abort_if($secret === '' || $request->getUser() !== 'postmark' || ! hash_equals($secret, (string) $request->getPassword()), 401);

        $message = new InboundMessage($request->json()->all());

        if ($message->isAutoReply()) {
            return response()->json(['status' => 'auto_reply']);
        }

        $incoming = $message->toIncoming();

        foreach ($message->recipients() as $to) {
            if (($status = $delivery->deliver($to, $incoming)) !== null) {
                return response()->json(['status' => $status]);
            }
        }

        return response()->json(['status' => 'unknown_address'], 403);
    }
}
