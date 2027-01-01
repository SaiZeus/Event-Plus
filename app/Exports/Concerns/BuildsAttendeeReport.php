<?php

namespace App\Exports\Concerns;

use App\Models\Attendee;
use App\Models\Event;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Shared by EventAttendeesSheet and EventCategoryAttendeesSheet so both
 * sheets have the same columns, the same numbers and the same look.
 */
trait BuildsAttendeeReport
{
    /** Cache of order id => [attendee id => net ticket price], used to share a group discount. */
    protected array $orderNetCache = [];

    /** Cache of sponsor id => Attendee (or null), and of order id => Extra Person unit price. */
    protected array $sponsorCache = [];
    protected array $extraPriceCache = [];

    /** attendee id => purchase number (1 = first buyer in the whole event). */
    protected array $purchaseNumbers = [];

    /* =========================================================
       LOOK
    ========================================================= */

    protected function palette(): array
    {
        return [
            'ink'         => 'FF1F2937',
            'muted'       => 'FF6B7280',
            'line'        => 'FFE5E7EB',
            'zebra'       => 'FFF9FAFB',
            'white'       => 'FFFFFFFF',
            'indigo_dark' => 'FF312E81',
            'indigo'      => 'FF4F46E5',
            'indigo_mid'  => 'FF6366F1',
            'indigo_soft' => 'FFEEF2FF',
            'indigo_text' => 'FF3730A3',
            'green_soft'  => 'FFDCFCE7',
            'green_text'  => 'FF166534',
            'amber_soft'  => 'FFFEF3C7',
            'amber_text'  => 'FF92400E',
            'gray_soft'   => 'FFF3F4F6',
            'red_text'    => 'FFB42318',
            'subtitle'    => 'FFC7D2FE',
        ];
    }

    protected function solid(string $argb): array
    {
        return ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => $argb]];
    }

    /* =========================================================
       COLUMNS  (one value per column)
    ========================================================= */

    protected function columnDefs(): array
    {
        // key => [heading, width]. Order here MUST match attendeeRow().
        return [
            'no'              => ['No.', 12],
            'reg_code'        => ['Reg Code', 16],
            'name'            => ['Runner Name', 26],
            'father'          => ['Father Name', 24],
            'bib'             => ['BIB', 14],
            'category'        => ['Category', 22],

            'type'            => ['Type', 14],
            'sponsor_name'    => ['Sponsor Name', 26],
            'sponsor_code'    => ['Sponsor Reg Code', 16],

            'promo_code'      => ['Promo Code', 18],
            'promo_value'     => ['Promo Value', 14],

            'group_deal'      => ['Group Buy Deal', 26],
            'group_qty'       => ['Group Buy Tickets', 14],
            'group_discount'  => ['Group Order Discount (MMK)', 20],
            'group_name'      => ['Group Name', 24],

            'order_no'        => ['Order No', 18],

            'email'           => ['Email', 30],
            'phone'           => ['Phone', 18],
            'viber'           => ['Viber', 18],
            'ice'             => ['Emergency (ICE)', 20],
            'nrc'             => ['NRC / Passport', 22],
            'country'         => ['Country', 16],

            'gender'          => ['Gender', 12],
            'dob'             => ['Date of Birth', 14],
            'nationality'     => ['Nationality', 16],
            'tshirt'          => ['T-shirt Size', 12],

            'blood'           => ['Blood Type', 12],
            'medical'         => ['Medical Condition', 14],
            'medical_details' => ['Medical Details', 32],
            'itra'            => ['ITRA', 10],
            'itra_details'    => ['ITRA Details', 28],

            'address'         => ['Address', 40],
            'experience'      => ['Experience', 40],
        ];
    }

    /** letter => [heading, width] */
    protected function reportColumns(): array
    {
        $columns = [];
        $i = 1;

        foreach ($this->columnDefs() as $def) {
            $columns[Coordinate::stringFromColumnIndex($i++)] = $def;
        }

        return $columns;
    }

    protected function columnLetter(string $key): string
    {
        $index = array_search($key, array_keys($this->columnDefs()), true);

        return Coordinate::stringFromColumnIndex($index + 1);
    }

    /* =========================================================
       DATA
    ========================================================= */

    protected function paidStatuses(): array
    {
        return ['paid', 'approved', 'completed'];
    }

    /**
     * Paid attendees of an event (optionally one category), earliest buyer first.
     * Numbers are counted across the whole event, the same as the attendees page.
     */
    protected function paidAttendees(Event $event, $categoryId = null): Collection
    {
        $all = Attendee::with(['ticketCategory', 'promoCode', 'order'])
            ->whereHas('ticketCategory', function ($q) use ($event) {
                $q->where('event_id', $event->id);
            })
            ->whereHas('order', function ($q) {
                $q->whereIn(DB::raw('LOWER(payment_status)'), $this->paidStatuses());
            })
            ->get()
            ->sortBy(function (Attendee $a) {
                // Extra Persons use their own registration time, everyone else the order time.
                $boughtAt = $this->isExtra($a)
                    ? $a->created_at
                    : ($a->order?->created_at ?? $a->created_at);

                return sprintf('%012d-%012d', $boughtAt?->getTimestamp() ?? 0, $a->id);
            })
            ->values();

        $this->purchaseNumbers = $all->pluck('id')->flip()->map(fn ($i) => $i + 1)->all();

        if (! is_null($categoryId)) {
            $all = $all->where('ticket_category_id', $categoryId)->values();
        }

        return $all;
    }

    /* =========================================================
       MONEY  (same rules as CheckoutController)
    ========================================================= */

    protected function isExtra(Attendee $attendee): bool
    {
        return $attendee->registration_type === 'extra_person';
    }

    protected function sponsorOf(Attendee $attendee): ?Attendee
    {
        $id = $attendee->sponsor_attendee_id;

        if (! $this->isExtra($attendee) || ! $id) {
            return null;
        }

        if (! array_key_exists($id, $this->sponsorCache)) {
            $this->sponsorCache[$id] = Attendee::find($id);
        }

        return $this->sponsorCache[$id];
    }

    /**
     * What was charged per Extra Person at the time of the order.
     * Extra Person orders have one flat price and no discounts, so the
     * order total is shared equally. A later price change does not affect it.
     */
    protected function extraPersonPrice(Attendee $attendee): float
    {
        $order = $attendee->order;

        if (! $order) {
            return 0.0;
        }

        if (! isset($this->extraPriceCache[$order->id])) {
            $this->extraPriceCache[$order->id] =
                (float) $order->total_amount / max(1, $order->attendees()->count());
        }

        return $this->extraPriceCache[$order->id];
    }

    protected function ticketPrice(Attendee $attendee): float
    {
        if ($this->isExtra($attendee)) {
            return $this->extraPersonPrice($attendee);
        }

        $category = $attendee->ticketCategory;

        if (! $category) {
            return 0.0;
        }

        $isForeigner = strtolower((string) $attendee->nationality) === 'foreigner';

        return ($isForeigner && $category->foreign_price)
            ? (float) $category->foreign_price
            : (float) $category->local_price;
    }

    protected function promoDiscount(Attendee $attendee, float $price): float
    {
        $promo = $attendee->promoCode;

        if (! $promo) {
            return 0.0;
        }

        $eventMatch = (int) $promo->event_id === (int) optional($attendee->ticketCategory)->event_id;
        $categoryMatch = is_null($promo->ticket_category_id)
            || (int) $promo->ticket_category_id === (int) $attendee->ticket_category_id;

        if (! $eventMatch || ! $categoryMatch) {
            return 0.0;
        }

        $discount = $promo->discount_type === 'percentage'
            ? $price * ((float) $promo->discount_value / 100)
            : (float) $promo->discount_value;

        return min($price, max(0.0, $discount));
    }

    /** This runner's share of the order's group buy discount, split by ticket price. */
    protected function groupDiscountShare(Attendee $attendee): float
    {
        $order = $attendee->order;

        if (! $order || ! $order->isGroupBuy() || (float) $order->group_buy_discount <= 0) {
            return 0.0;
        }

        if (! isset($this->orderNetCache[$order->id])) {
            $order->loadMissing('attendees.ticketCategory', 'attendees.promoCode');

            $nets = [];

            foreach ($order->attendees as $member) {
                $price = $this->ticketPrice($member);
                $nets[$member->id] = max(0.0, $price - $this->promoDiscount($member, $price));
            }

            $this->orderNetCache[$order->id] = $nets;
        }

        $nets = $this->orderNetCache[$order->id];
        $sum = array_sum($nets);

        if ($sum <= 0) {
            return 0.0;
        }

        return (float) $order->group_buy_discount * (($nets[$attendee->id] ?? 0) / $sum);
    }

    protected function financials(Attendee $attendee): array
    {
        $gross = $this->ticketPrice($attendee);
        $promo = $this->promoDiscount($attendee, $gross);
        $group = $this->groupDiscountShare($attendee);

        return [
            'gross' => $gross,
            'promo' => $promo,
            'group' => $group,
            'net'   => max(0.0, $gross - $promo - $group),
        ];
    }

    protected function totals(Collection $attendees): array
    {
        $totals = ['tickets' => $attendees->count(), 'gross' => 0.0, 'promo' => 0.0, 'group' => 0.0, 'net' => 0.0];

        foreach ($attendees as $attendee) {
            $f = $this->financials($attendee);

            $totals['gross'] += $f['gross'];
            $totals['promo'] += $f['promo'];
            $totals['group'] += $f['group'];
            $totals['net']   += $f['net'];
        }

        return $totals;
    }

    protected function groupBuyStats(Collection $attendees): array
    {
        $groupAttendees = $attendees->filter(fn ($a) => $a->order && $a->order->isGroupBuy());
        $orders = $groupAttendees->pluck('order')->unique('id');

        return [
            'runners'  => $groupAttendees->count(),
            'orders'   => $orders->count(),
            'discount' => (float) $orders->sum('group_buy_discount'),
        ];
    }

    protected function buildBreakdown(Event $event, Collection $allPaid): array
    {
        $byCategory = $allPaid->groupBy('ticket_category_id');

        return $event->ticketCategories->map(function ($category) use ($byCategory) {
            $members = $byCategory->get($category->id, collect());
            $t = $this->totals($members);

            return [
                'name'    => $category->name,
                'tickets' => $t['tickets'],
                'gross'   => $t['gross'],
                'promo'   => $t['promo'],
                'group'   => $t['group'],
                'net'     => $t['net'],
            ];
        })->values()->all();
    }

    protected function money($amount): string
    {
        return rtrim(rtrim(number_format((float) $amount, 2), '0'), '.');
    }

    /** One row of values, in the same order as columnDefs(). */
    protected function attendeeRow(Attendee $attendee): array
    {
        $promo = $attendee->promoCode;
        $promoCode = $promo ? $promo->code : '—';
        $promoValue = '—';
        if ($promo) {
            $promoValue = $promo->discount_type === 'percentage'
                ? $promo->discount_value . '%'
                : number_format($promo->discount_value) . ' MMK';
        }

        $order = $attendee->order;
        $isGroup = $order && $order->isGroupBuy();

        $groupDeal = '—';
        $groupQty = '';
        $groupDiscount = '';
        if ($isGroup) {
            $groupDeal = $order->group_buy_name ?: $order->group_buy_quantity . '-ticket group';
            $groupQty = (int) $order->group_buy_quantity;        // numeric
            $groupDiscount = (float) $order->group_buy_discount; // numeric
        }

        $dob = 'N/A';
        if ($attendee->date_of_birth) {
            try {
                $dob = Carbon::parse($attendee->date_of_birth)->format('Y-m-d');
            } catch (\Exception $e) {
                $dob = (string) $attendee->date_of_birth;
            }
        }

        $hasMedical = strtolower((string) $attendee->has_medical_condition) === 'yes';
        $hasItra    = strtolower((string) $attendee->itra) === 'yes';

        $sponsor = $this->sponsorOf($attendee);

        return [
            $this->purchaseNumbers[$attendee->id] ?? '',
            (string) ($attendee->ticket_code ?? ''),
            (string) ($attendee->full_name ?? ''),
            (string) ($attendee->father_name ?? ''),
            (string) ($attendee->bib_number ?? $attendee->bib_name ?? ''),
            (string) (optional($attendee->ticketCategory)->name ?? ''),

            $this->isExtra($attendee) ? 'Extra Person' : 'Original',
            (string) ($sponsor->full_name ?? ''),
            (string) ($sponsor->ticket_code ?? ''),

            $promoCode,
            $promoValue,

            $groupDeal,
            $groupQty,
            $groupDiscount,
            (string) ($order->group_name ?? ''),

            (string) ($order->order_number ?? ''),

            (string) ($attendee->email ?? ''),
            (string) ($attendee->phone ?? ''),
            (string) ($attendee->viber ?? ''),
            (string) ($attendee->emergency_contact ?? ''),
            (string) ($attendee->nrc_passport ?? ''),
            (string) ($attendee->country ?? ''),

            ucfirst((string) ($attendee->gender ?? 'N/A')),
            $dob,
            (string) ($attendee->nationality ?? 'N/A'),
            (string) ($attendee->tshirt_size ?? 'N/A'),

            (string) ($attendee->blood_type ?? 'N/A'),
            $hasMedical ? 'Yes' : 'No',
            $hasMedical ? (string) ($attendee->medical_details ?? '') : '',
            $hasItra ? 'Yes' : 'No',
            $hasItra ? (string) ($attendee->itra_details ?? '') : '',

            (string) ($attendee->address ?? 'N/A'),
            (string) ($attendee->experience ?? 'N/A'),
        ];
    }

    /* =========================================================
       WRITING THE SHEET
    ========================================================= */

    /**
     * $report = [
     *   'title'     => string,
     *   'subtitle'  => string,
     *   'tab'       => argb colour of the sheet tab,
     *   'cards'     => [ ['label','value','from','to','tone','format'?], ... ],
     *   'breakdown' => (optional) rows from buildBreakdown(),
     * ]
     */
    protected function writeReport(Worksheet $sheet, Event $event, Collection $attendees, array $report): void
    {
        $c = $this->palette();
        $columns = $this->reportColumns();
        $last = array_key_last($columns);

        $sheet->setShowGridlines(false);
        $sheet->getTabColor()->setARGB($report['tab'] ?? $c['indigo']);
        $sheet->getParent()->getDefaultStyle()->getFont()->setName('Calibri')->setSize(10);

        foreach ($columns as $letter => [$heading, $width]) {
            $sheet->getColumnDimension($letter)->setWidth($width);
        }

        /* ---------- Title band ---------- */
        $sheet->mergeCells("A1:{$last}1");
        $sheet->mergeCells("A2:{$last}2");
        $sheet->setCellValue('A1', $report['title']);
        $sheet->setCellValue('A2', $report['subtitle']);

        $sheet->getStyle("A1:{$last}2")->applyFromArray(['fill' => $this->solid($c['indigo_dark'])]);
        $sheet->getStyle('A1')->applyFromArray([
            'font' => ['bold' => true, 'size' => 17, 'color' => ['argb' => $c['white']]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER, 'indent' => 1],
        ]);
        $sheet->getStyle('A2')->applyFromArray([
            'font' => ['size' => 10, 'color' => ['argb' => $c['subtitle']]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER, 'indent' => 1],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(40);
        $sheet->getRowDimension(2)->setRowHeight(22);
        $sheet->getRowDimension(3)->setRowHeight(10);

        /* ---------- Summary cards (rows 4-5) ---------- */
        $tones = [
            'indigo' => [$c['indigo_soft'], $c['indigo_text']],
            'green'  => [$c['green_soft'], $c['green_text']],
            'amber'  => [$c['amber_soft'], $c['amber_text']],
            'gray'   => [$c['gray_soft'], $c['ink']],
        ];

        foreach ($report['cards'] as $card) {
            [$fill, $text] = $tones[$card['tone'] ?? 'indigo'];
            $from = $card['from'];
            $to = $card['to'];

            $sheet->mergeCells("{$from}4:{$to}4");
            $sheet->mergeCells("{$from}5:{$to}5");
            $sheet->setCellValue("{$from}4", strtoupper($card['label']));
            $sheet->setCellValue("{$from}5", $card['value']);

            $sheet->getStyle("{$from}4:{$to}5")->applyFromArray([
                'fill' => $this->solid($fill),
                'borders' => ['outline' => ['borderStyle' => Border::BORDER_THICK, 'color' => ['argb' => $c['white']]]],
            ]);
            $sheet->getStyle("{$from}4")->applyFromArray([
                'font' => ['bold' => true, 'size' => 8, 'color' => ['argb' => $c['muted']]],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_BOTTOM, 'indent' => 1],
            ]);
            $sheet->getStyle("{$from}5")->applyFromArray([
                'font' => ['bold' => true, 'size' => 17, 'color' => ['argb' => $text]],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER, 'indent' => 1],
            ]);

            if (! empty($card['format'])) {
                $sheet->getStyle("{$from}5")->getNumberFormat()->setFormatCode($card['format']);
            }
        }

        $sheet->getRowDimension(4)->setRowHeight(20);
        $sheet->getRowDimension(5)->setRowHeight(34);
        $sheet->getRowDimension(6)->setRowHeight(12);

        $row = 7;

        /* ---------- Category breakdown ---------- */
        if (! empty($report['breakdown'])) {
            $sheet->setCellValue("A{$row}", 'TICKET CATEGORY BREAKDOWN');
            $sheet->getStyle("A{$row}")->applyFromArray([
                'font' => ['bold' => true, 'size' => 11, 'color' => ['argb' => $c['indigo_dark']]],
                'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
            ]);
            $sheet->getRowDimension($row)->setRowHeight(24);
            $row++;

            $sheet->mergeCells("A{$row}:B{$row}");
            $heads = [
                'A' => 'Category',
                'C' => 'Tickets Sold',
                'D' => 'Gross Sales (MMK)',
                'E' => 'Promo Discounts',
                'F' => 'Group Buy Discounts',
                'G' => 'Net Revenue (MMK)',
            ];
            foreach ($heads as $letter => $text) {
                $sheet->setCellValue("{$letter}{$row}", $text);
            }
            $sheet->getStyle("A{$row}:G{$row}")->applyFromArray([
                'font' => ['bold' => true, 'size' => 9, 'color' => ['argb' => $c['white']]],
                'fill' => $this->solid($c['indigo_mid']),
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
                'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => $c['indigo']]]],
            ]);
            $sheet->getRowDimension($row)->setRowHeight(30);
            $row++;

            $first = $row;
            $sum = ['tickets' => 0, 'gross' => 0.0, 'promo' => 0.0, 'group' => 0.0, 'net' => 0.0];

            foreach ($report['breakdown'] as $i => $item) {
                $sheet->mergeCells("A{$row}:B{$row}");
                $sheet->setCellValue("A{$row}", $item['name']);
                $sheet->setCellValue("C{$row}", $item['tickets']);
                $sheet->setCellValue("D{$row}", $item['gross']);
                $sheet->setCellValue("E{$row}", $item['promo']);
                $sheet->setCellValue("F{$row}", $item['group']);
                $sheet->setCellValue("G{$row}", $item['net']);

                if ($i % 2 === 1) {
                    $sheet->getStyle("A{$row}:G{$row}")->applyFromArray(['fill' => $this->solid($c['zebra'])]);
                }

                foreach (['tickets', 'gross', 'promo', 'group', 'net'] as $key) {
                    $sum[$key] += $item[$key];
                }

                $sheet->getRowDimension($row)->setRowHeight(22);
                $row++;
            }

            // Totals
            $sheet->mergeCells("A{$row}:B{$row}");
            $sheet->setCellValue("A{$row}", 'TOTAL');
            $sheet->setCellValue("C{$row}", $sum['tickets']);
            $sheet->setCellValue("D{$row}", $sum['gross']);
            $sheet->setCellValue("E{$row}", $sum['promo']);
            $sheet->setCellValue("F{$row}", $sum['group']);
            $sheet->setCellValue("G{$row}", $sum['net']);

            $totalRow = $row;

            $sheet->getStyle("A{$first}:G{$totalRow}")->applyFromArray([
                'font' => ['size' => 10, 'color' => ['argb' => $c['ink']]],
                'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => $c['line']]]],
                'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
            ]);
            $sheet->getStyle("A{$first}:A{$totalRow}")->applyFromArray([
                'font' => ['bold' => true],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'indent' => 1],
            ]);
            $sheet->getStyle("C{$first}:C{$totalRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("D{$first}:G{$totalRow}")->getNumberFormat()->setFormatCode('#,##0');
            $sheet->getStyle("D{$first}:G{$totalRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT)->setIndent(1);
            $sheet->getStyle("F{$first}:F{$totalRow}")->getFont()->getColor()->setARGB($c['amber_text']);
            $sheet->getStyle("G{$first}:G{$totalRow}")->applyFromArray([
                'font' => ['bold' => true, 'color' => ['argb' => $c['green_text']]],
            ]);
            $sheet->getStyle("A{$totalRow}:G{$totalRow}")->applyFromArray([
                'font' => ['bold' => true],
                'fill' => $this->solid($c['indigo_soft']),
                'borders' => ['top' => ['borderStyle' => Border::BORDER_MEDIUM, 'color' => ['argb' => $c['indigo']]]],
            ]);
            $sheet->getRowDimension($totalRow)->setRowHeight(26);

            $row = $totalRow + 2;
        }

        /* ---------- Participants table ---------- */
        $sheet->setCellValue("A{$row}", 'PARTICIPANTS');
        $sheet->getStyle("A{$row}")->applyFromArray([
            'font' => ['bold' => true, 'size' => 11, 'color' => ['argb' => $c['indigo_dark']]],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension($row)->setRowHeight(24);
        $row++;

        $headerRow = $row;

        foreach ($columns as $letter => [$heading, $width]) {
            $sheet->setCellValue("{$letter}{$headerRow}", $heading);
        }

        $sheet->getStyle("A{$headerRow}:{$last}{$headerRow}")->applyFromArray([
            'font' => ['bold' => true, 'size' => 10, 'color' => ['argb' => $c['white']]],
            'fill' => $this->solid($c['indigo']),
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => $c['indigo_text']]]],
        ]);
        $sheet->getRowDimension($headerRow)->setRowHeight(34);

        $dataRow = $headerRow + 1;
        $firstData = $dataRow;
        $groupRows = [];
        $medicalRows = [];
        $extraRows = [];

        foreach ($attendees as $index => $attendee) {
            $i = 1;

            foreach ($this->attendeeRow($attendee) as $value) {
                $cell = Coordinate::stringFromColumnIndex($i++) . $dataRow;

                if (is_int($value) || is_float($value)) {
                    $sheet->setCellValue($cell, $value);
                } else {
                    $sheet->setCellValueExplicit($cell, $value, DataType::TYPE_STRING);
                }
            }

            if ($attendee->order && $attendee->order->isGroupBuy()) {
                $groupRows[] = $dataRow;
            }

            if (strtolower((string) $attendee->has_medical_condition) === 'yes') {
                $medicalRows[] = $dataRow;
            }

            if ($this->isExtra($attendee)) {
                $extraRows[] = $dataRow;
            }

            if ($index % 2 === 1) {
                $sheet->getStyle("A{$dataRow}:{$last}{$dataRow}")->applyFromArray(['fill' => $this->solid($c['zebra'])]);
            }

            $sheet->getRowDimension($dataRow)->setRowHeight(30);
            $dataRow++;
        }

        $lastData = $dataRow - 1;

        if ($lastData >= $firstData) {
            $L = fn (string $key) => $this->columnLetter($key);
            $range = fn (string $key) => $L($key) . $firstData . ':' . $L($key) . $lastData;

            $sheet->getStyle("A{$firstData}:{$last}{$lastData}")->applyFromArray([
                'font' => ['size' => 9, 'color' => ['argb' => $c['ink']]],
                'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => $c['line']]]],
                'alignment' => ['vertical' => Alignment::VERTICAL_TOP, 'wrapText' => true],
            ]);

            // Purchase number
            $sheet->getStyle($range('no'))->applyFromArray([
                'font' => ['bold' => true],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
            ]);

            // Reg code and name stand out
            $sheet->getStyle($range('reg_code'))->applyFromArray([
                'font' => ['bold' => true, 'size' => 10, 'color' => ['argb' => $c['indigo_text']]],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
            ]);
            $sheet->getStyle($range('name'))->getFont()->setBold(true)->setSize(10);

            // Short values read better centred
            foreach (['bib', 'type', 'sponsor_code', 'promo_value', 'group_qty', 'gender', 'dob', 'tshirt', 'blood', 'medical', 'itra', 'nrc'] as $key) {
                $sheet->getStyle($range($key))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            }

            // Promo code
            $sheet->getStyle($range('promo_code'))->getFont()->getColor()->setARGB($c['indigo_text']);

            // Group buy: quiet by default, amber on group rows
            $sheet->getStyle($range('group_deal'))->getFont()->getColor()->setARGB('FF9CA3AF');
            $sheet->getStyle($range('group_discount'))->getNumberFormat()->setFormatCode('#,##0');
            $sheet->getStyle($range('group_discount'))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $sheet->getStyle($range('group_name'))->applyFromArray([
                'font' => ['bold' => true, 'color' => ['argb' => $c['amber_text']]],
            ]);

            foreach ($groupRows as $r) {
                $sheet->getStyle($L('group_deal') . $r . ':' . $L('group_discount') . $r)->applyFromArray([
                    'fill' => $this->solid($c['amber_soft']),
                    'font' => ['bold' => true, 'color' => ['argb' => $c['amber_text']]],
                ]);
            }

            // Extra Persons stand out in the Type and Sponsor columns
            foreach ($extraRows as $r) {
                $sheet->getStyle($L('type') . $r . ':' . $L('sponsor_code') . $r)->applyFromArray([
                    'fill' => $this->solid($c['indigo_soft']),
                    'font' => ['bold' => true, 'color' => ['argb' => $c['indigo_text']]],
                ]);
            }

            // Medical condition in red so it isn't missed
            foreach ($medicalRows as $r) {
                $sheet->getStyle($L('medical') . $r . ':' . $L('medical_details') . $r)
                    ->getFont()->setBold(true)->getColor()->setARGB($c['red_text']);
            }

            $sheet->setAutoFilter("A{$headerRow}:{$last}{$lastData}");
        }

        /* ---------- View and print ---------- */
        $sheet->freezePane('A' . ($headerRow + 1));
        $sheet->getSheetView()->setZoomScale(90);

        $sheet->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE);
        $sheet->getPageSetup()->setPaperSize(PageSetup::PAPERSIZE_A4);
        $sheet->getPageSetup()->setFitToWidth(1);
        $sheet->getPageSetup()->setFitToHeight(0);
        $sheet->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd($headerRow, $headerRow);
        $sheet->getPageMargins()->setLeft(0.3)->setRight(0.3)->setTop(0.4)->setBottom(0.5);
        $sheet->getHeaderFooter()->setOddFooter(
            '&L&8' . str_replace('&', '&&', $event->title) . '&R&8Page &P of &N'
        );
    }

    protected function reportSubtitle(Event $event): string
    {
        $parts = [];

        if ($event->event_date) {
            try {
                $parts[] = Carbon::parse($event->event_date)->format('D, d M Y');
            } catch (\Exception $e) {
                // skip an unreadable date
            }
        }

        if (filled($event->location)) {
            $parts[] = $event->location;
        }

        $parts[] = 'Status: ' . ucfirst((string) $event->status);
        $parts[] = 'Generated ' . now()->format('d M Y, H:i');

        return implode('   •   ', $parts);
    }
}