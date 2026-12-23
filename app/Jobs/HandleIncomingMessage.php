<?php

namespace App\Jobs;

use App\Models\Conversation;
use App\Services\AiService;
use App\Services\WhatsAppService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class HandleIncomingMessage implements ShouldQueue
{
    use Queueable;

    /**
     * Create a new job instance.
     */
    public function __construct(public Conversation $conversation)
    {
    }

    /**
     * Execute the job: for now, echo the customer's latest message back.
     */
    public function handle(WhatsAppService $whatsApp, AiService $ai): void
    {
        $conversation = $this->conversation;

        // AI is switched off for this conversation: staff will reply.
        if (! $conversation->ai_enabled) {
            return;
        }

        $incoming = $conversation->messages()
            ->where('direction', 'in')
            ->latest('id')
            ->first();

        if (! $incoming || $incoming->body === null) {
            return; // nothing to reply to (e.g. a media message with no text)
        }

        $replyText = $ai->reply($this->conversation);

        if (! $replyText) {
            return; // klau tak jadi staff yg reply
        }

        $response = $whatsApp->sendText($conversation->contact->phone, $replyText);

        $conversation->messages()->create([
            'direction'   => 'out',
            'sender'      => 'ai',
            'body'        => $replyText,
            'external_id' => $response['messages'][0]['id'] ?? null,
            'sent_at'     => now(),
        ]);

        $conversation->update(['last_message_at' => now()]);
    }
}
