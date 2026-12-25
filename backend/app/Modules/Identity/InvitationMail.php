<?php

namespace App\Modules\Identity;

use App\Modules\Identity\Models\Invitation;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Never queued: a queued copy would keep the link in the database. */
class InvitationMail extends Notification
{
    public function __construct(private Invitation $invitation, private Tenant $business, private string $token) {}

    public function via(): array
    {
        return ['mail'];
    }

    public function link(): string
    {
        // After the #, so that browsers do not send it to any server or write it in one's log.
        return config('app.tenant_app_url').'/invitation#'.$this->token;
    }

    public function toMail(): MailMessage
    {
        $about = ['business' => $this->business->business_name, 'app' => config('app.name')];

        return (new MailMessage)
            ->subject(__('Your invitation to :business', $about))
            ->greeting(__('Hello :name,', ['name' => $this->invitation->name]))
            ->line($this->invitation->is_owner ? __(':business is ready on :app.', $about) : __('You have been invited to work in :business on :app.', $about))
            ->action(__('Accept the invitation'), $this->link())
            ->line(__('The link works once, until :time.', ['time' => $this->invitation->expires_at->timezone($this->business->timezone)->format('d-m-Y h:i A')]))
            ->line(__('If you did not expect this, you can ignore this email.'));
    }
}
