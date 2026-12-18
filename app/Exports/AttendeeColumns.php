<?php

namespace App\Exports;

use Carbon\Carbon;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;

class AttendeeColumns
{
    public static function headings(): array
    {
        return [
            'Reg Code', 'Runner Name', 'Father Name', 'BIB', 'Category',
            'Promo Code', 'Promo Discount',
            'Email', 'Phone', 'Viber',
            'Emergency (ICE)', 'NRC / Passport', 'Country',
            'Gender', 'Date of Birth', 'Nationality', 'T-Shirt Size',
            'Blood Type', 'Medical Condition', 'Medical Details', 'ITRA', 'ITRA Details',
            'Address', 'Experience',
        ];
    }

    public static function widths(): array
    {
        $widths = [15, 25, 25, 12, 20, 16, 16, 30, 18, 18, 25, 22, 15, 10, 14, 16, 12, 12, 18, 35, 10, 30, 45, 35];
        $out = [];
        foreach ($widths as $i => $w) {
            $out[Coordinate::stringFromColumnIndex($i + 1)] = $w;
        }
        return $out;
    }

    public static function lastColumn(): string
    {
        return Coordinate::stringFromColumnIndex(count(self::headings()));
    }

    // 1-based column indexes that must stay text (keeps leading zeros, e.g. 09xxxxxxx)
    public static function textColumns(): array
    {
        return ['D', 'I', 'J', 'K', 'L'];
    }

    public static function row($attendee): array
    {
        $promo = $attendee->promoCode;
        $promoCode = '';
        $promoDiscount = '';
        if ($promo) {
            $promoCode = $promo->code;
            $promoDiscount = $promo->discount_type === 'percentage'
                ? $promo->discount_value . '%'
                : number_format($promo->discount_value) . ' MMK';
        }

        $dob = '';
        if ($attendee->date_of_birth) {
            try {
                $dob = Carbon::parse($attendee->date_of_birth)->format('Y-m-d');
            } catch (\Exception $e) {
                $dob = (string) $attendee->date_of_birth;
            }
        }

        $hasMedical = strtolower((string) $attendee->has_medical_condition) === 'yes';
        $hasItra = strtolower((string) $attendee->itra) === 'yes';

        return [
            $attendee->ticket_code ?? '',
            $attendee->full_name ?? '',
            $attendee->father_name ?? '',
            $attendee->bib_number ?? $attendee->bib_name ?? '',
            optional($attendee->ticketCategory)->name ?? '',
            $promoCode,
            $promoDiscount,
            $attendee->email ?? '',
            $attendee->phone ?? '',
            $attendee->viber ?? '',
            $attendee->emergency_contact ?? '',
            $attendee->nrc_passport ?? '',
            $attendee->country ?? '',
            ucfirst($attendee->gender ?? ''),
            $dob,
            $attendee->nationality ?? '',
            $attendee->tshirt_size ?? '',
            $attendee->blood_type ?? '',
            $hasMedical ? 'Yes' : 'No',
            $hasMedical ? ($attendee->medical_details ?? '') : '',
            $hasItra ? 'Yes' : 'No',
            $hasItra ? ($attendee->itra_details ?? '') : '',
            $attendee->address ?? '',
            $attendee->experience ?? '',
        ];
    }

    public static function sort($attendees)
    {
        return $attendees->sort(function ($a, $b) {
            preg_match('/(\d+)/', (string) ($a->ticket_code ?? ''), $mA);
            preg_match('/(\d+)/', (string) ($b->ticket_code ?? ''), $mB);

            $numA = isset($mA[1]) ? (int) $mA[1] : PHP_INT_MAX;
            $numB = isset($mB[1]) ? (int) $mB[1] : PHP_INT_MAX;

            return $numA === $numB
                ? ((int) $a->id) <=> ((int) $b->id)
                : $numA <=> $numB;
        })->values();
    }
}
