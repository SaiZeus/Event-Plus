<?php

namespace App\Exports;

use App\Models\Event;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class EventAttendeesExport implements WithMultipleSheets
{
    protected $event;

    public function __construct(Event $event)
    {
        $this->event = $event;
    }

    public function sheets(): array
    {
        $sheets = [];

        // Sheet 1: All Attendees & Summary Stats (using EventAttendeesSheet or EventAllAttendeesSheet)
        $sheets[] = new EventAttendeesSheet($this->event, null, 'All');

        // Subsequent sheets: one worksheet for every ticket category.
        // Excel forbids certain characters and limits worksheet names to 31 characters.
        $usedNames = ['all' => true];

        // Extra Persons with their sponsors (they also remain in the sheets above and below).
        $sheets[] = new EventExtraPersonsSheet($this->event);
        $usedNames[mb_strtolower(EventExtraPersonsSheet::TITLE)] = true;

        foreach ($this->event->ticketCategories as $category) {
            $baseName = preg_replace('/[\\\\\/\?\*\[\]:]/', '', (string) $category->name);
            $baseName = trim($baseName);
            $baseName = $baseName !== '' ? $baseName : 'Category ' . $category->id;
            $baseName = mb_substr($baseName, 0, 31);

            $sheetName = $baseName;
            $suffix = 2;

            while (isset($usedNames[mb_strtolower($sheetName)])) {
                $ending = ' (' . $suffix . ')';
                $sheetName = mb_substr($baseName, 0, 31 - mb_strlen($ending)) . $ending;
                $suffix++;
            }

            $usedNames[mb_strtolower($sheetName)] = true;
            $sheets[] = new EventCategoryAttendeesSheet($this->event, $category->id, $sheetName);
        }

        return $sheets;
    }
}