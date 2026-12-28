<?php

namespace App\Exports;

use App\Models\Attendee;
use App\Models\Event;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class EventExtraPersonsSheet extends DefaultValueBinder implements
    FromCollection,
    WithHeadings,
    WithMapping,
    WithTitle,
    WithStyles,
    WithCustomValueBinder,
    ShouldAutoSize
{
    public const TITLE = 'Extra Persons';

    protected $event;

    protected $sponsors;

    public function __construct(Event $event)
    {
        $this->event = $event;
        $this->sponsors = collect();
    }

    public function collection()
    {
        $attendees = Attendee::with(['ticketCategory', 'order'])
            ->where('registration_type', 'extra_person')
            ->whereHas('order', function ($query) {
                $query->where('event_id', $this->event->id)
                    ->whereIn('payment_status', ['paid', 'approved', 'completed']);
            })
            ->orderBy('sponsor_attendee_id')
            ->orderBy('id')
            ->get();

        // Load all sponsors in one query.
        $this->sponsors = Attendee::whereIn('id', $attendees->pluck('sponsor_attendee_id')->filter()->unique())
            ->get()
            ->keyBy('id');

        return $attendees;
    }

    public function headings(): array
    {
        return [
            'Ticket Code',
            'BIB Number',
            'Full Name',
            'Category',
            'NRC / Passport',
            'Email',
            'Phone',
            'Nationality',
            'Gender',
            'T-shirt Size',
            'Order Number',
            'Sponsor Name',
            'Sponsor Ticket Code',
            'Sponsor NRC / Passport',
            'Sponsor Phone',
        ];
    }

    public function map($attendee): array
    {
        $sponsor = $this->sponsors->get($attendee->sponsor_attendee_id);

        return [
            $attendee->ticket_code,
            $attendee->bib_number,
            $attendee->full_name,
            $attendee->ticketCategory?->name,
            $attendee->nrc_passport,
            $attendee->email,
            $attendee->phone,
            $attendee->nationality,
            $attendee->gender,
            $attendee->tshirt_size,
            $attendee->order?->order_number,
            $sponsor?->full_name,
            $sponsor?->ticket_code,
            $sponsor?->nrc_passport,
            $sponsor?->phone,
        ];
    }

    // Keep everything as text: preserves leading zeros and blocks Excel formulas.
    public function bindValue(Cell $cell, $value)
    {
        $cell->setValueExplicit((string) $value, DataType::TYPE_STRING);

        return true;
    }

    public function title(): string
    {
        return self::TITLE;
    }

    public function styles(Worksheet $sheet)
    {
        return [
            1 => ['font' => ['bold' => true]],
        ];
    }
}