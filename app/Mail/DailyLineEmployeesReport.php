<?php

namespace App\Mail;

use App\Models\Line;
use Carbon\CarbonInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;

class DailyLineEmployeesReport extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * Create a new message instance.
     *
     * @param  array{line: Line, employees: Collection<int, array{code: string, name: string, positions: list<string>}>}  $row
     */
    public function __construct(
        protected CarbonInterface $date,
        protected array $row,
    ) {}

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "ASIGNACIÓN {$this->row['line']->name} - {$this->date->format('d-m-Y')}",
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            view: 'emails.daily-line-employees-report',
            with: [
                'date' => $this->date->format('d/m/Y'),
                'lines' => collect([$this->row]),
                'logoUrl' => config('mail.logo_url'),
            ],
        );
    }

    /**
     * Get the attachments for the message.
     *
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        return [];
    }
}
