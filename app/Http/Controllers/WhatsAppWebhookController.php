<?php

namespace App\Http\Controllers;

use App\Jobs\HandleIncomingMessage;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

class WhatsAppWebhookController extends Controller
{

    public function verify(Request $request)
    {
        $mode      = $request->query('hub_mode');
        $token     = $request->query('hub_verify_token');
        $challenge = $request->query('hub_challenge');

        if ($mode === 'subscribe' && $token === config('services.whatsapp.verify_token')) {
            return response($challenge, 200);
        }

        return response('Forbidden', 403);
    }

    /**
     * Incoming webhook events (POST): save inbound messages.
     */
    public function receive(Request $request)
    {
        Log::info('WhatsApp webhook', $request->all());

        $message = $request->input('entry.0.changes.0.value.messages.0');
        $profile = $request->input('entry.0.changes.0.value.contacts.0');

        // Status updates (sent/delivered/read) have no "messages" — nothing to save.
        if (! $message) {
            return response()->json(['status' => 'ignored'], 200);
        }

        // Skip duplicates: Meta can deliver the same webhook more than once.
        if (Message::where('external_id', $message['id'])->exists()) {
            return response()->json(['status' => 'duplicate'], 200);
        }

        $contact = Contact::firstOrCreate(['phone' => $message['from']]);

        $name = $profile['profile']['name'] ?? null;
        if ($name && $contact->name !== $name) {
            $contact->update(['name' => $name]);
        }

        $conversation = Conversation::firstOrCreate([
            'contact_id' => $contact->id,
            'channel'    => 'whatsapp',
        ]);

        $sentAt = isset($message['timestamp'])
            ? Carbon::createFromTimestamp($message['timestamp'])
            : now();

        $conversation->messages()->create([
            'external_id' => $message['id'],
            'body'        => $message['text']['body'] ?? null,
            'direction'   => 'in',
            'sender'      => 'contact',
            'sent_at'     => $sentAt,
        ]);

        $conversation->update(['last_message_at' => $sentAt]);

        HandleIncomingMessage::dispatch($conversation);

        return response()->json(['status' => 'ok'], 200);
    }


}
