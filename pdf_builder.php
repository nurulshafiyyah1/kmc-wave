<?php
declare(strict_types=1);

final class PdfBuilder
{
    public const A4_WIDTH = 595.28;
    public const A4_HEIGHT = 841.89;

    public const COLOR_BRAND = [0.18, 0.27, 0.41];
    public const COLOR_PRIMARY = [0.20, 0.38, 0.61];
    public const COLOR_ACCENT = [0.24, 0.39, 0.61];
    public const COLOR_TEXT = [0.13, 0.19, 0.25];
    public const COLOR_MUTED = [0.36, 0.42, 0.48];
    public const COLOR_SURFACE = [0.96, 0.97, 0.98];
    public const COLOR_BORDER = [0.83, 0.85, 0.90];
    public const COLOR_WHITE = [1, 1, 1];
    public const COLOR_OK_BG = [0.93, 0.96, 0.95];
    public const COLOR_OK = [0.18, 0.42, 0.31];
    public const COLOR_DANGER_BG = [0.98, 0.95, 0.95];
    public const COLOR_DANGER = [0.56, 0.23, 0.23];
    public const COLOR_INFO_BG = [0.94, 0.95, 0.97];

    private const FONTS = [
        'F1' => 'Helvetica',
        'F2' => 'Helvetica-Bold',
        'F3' => 'Helvetica-Oblique',
    ];

    private const MAX_PIXELS = 6000000;
    private const MAX_SIDE = 1200;

    private float $pageWidth;
    private float $pageHeight;
    private float $margin;
    private float $contentWidth;
    private float $y = 0.0;
    private string $titleText = '';

    /** @var array<int, array{content: string, images: array<string, array>}> */
    private array $pages = [];
    private string $content = '';
    /** @var array<string, array{w: int, h: int, data: string}> */
    private array $images = [];
    private string $footerText = '';

    public function __construct(
        float $pageWidth = self::A4_WIDTH,
        float $pageHeight = self::A4_HEIGHT,
        float $margin = 42.0
    ) {
        $this->pageWidth = $pageWidth;
        $this->pageHeight = $pageHeight;
        $this->margin = $margin;
        $this->contentWidth = $pageWidth - ($margin * 2);
    }

    public function pageWidth(): float
    {
        return $this->pageWidth;
    }

    public function contentWidth(): float
    {
        return $this->contentWidth;
    }

    public function cursor(): float
    {
        return $this->y;
    }

    public function skip(float $points): void
    {
        $this->y += $points;
    }

    public function startDocument(string $titleText, string $subtitle, string $footerText): void
    {
        $this->titleText = $titleText;
        $this->footerText = $footerText;
        $this->beginPage();
        $this->rect($this->margin, $this->y, $this->contentWidth, 62, self::COLOR_SURFACE, null);
        $this->rect($this->margin, $this->y, 4, 62, self::COLOR_PRIMARY, null);
        $this->textAt($this->margin + 16, $this->y + 24, $titleText, 'F2', 19, self::COLOR_BRAND);
        if ($subtitle !== '') {
            $this->textAt($this->margin + 16, $this->y + 45, $subtitle, 'F1', 9.5, self::COLOR_MUTED);
        }
        $this->y += 82;
    }

    private function beginPage(): void
    {
        if ($this->content !== '') {
            $this->pages[] = ['content' => $this->content, 'images' => $this->images];
        }
        $this->content = '';
        $this->images = [];
        $this->y = $this->margin;
    }

    public function ensureSpace(float $points): void
    {
        if ($this->y + $points <= $this->pageHeight - $this->margin - 18) {
            return;
        }
        $this->beginPage();
        $titleFont = 12.0;
        $this->textAt($this->margin, $this->y + $titleFont, $this->titleText, 'F2', $titleFont, self::COLOR_BRAND);
        $ruleY = $this->y + $titleFont + 6;
        $this->line($this->margin, $ruleY, $this->margin + $this->contentWidth, $ruleY, self::COLOR_BORDER, 0.8);
        $this->y += $titleFont + 20;
    }


    public function rect(float $x, float $y, float $w, float $h, ?array $fill, ?array $stroke, float $strokeWidth = 0.6): void
    {
        $operator = 'S';
        $ops = '';
        if ($fill !== null) {
            $ops .= $this->colorFill($fill);
        }
        if ($stroke !== null) {
            $ops .= $this->colorStroke($stroke) . $this->num($strokeWidth) . " w\n";
        }
        if ($fill !== null && $stroke !== null) {
            $operator = 'B';
        } elseif ($fill !== null) {
            $operator = 'f';
        }
        $ops .= $this->num($x) . ' ' . $this->num($this->pageHeight - $y - $h)
            . ' ' . $this->num($w) . ' ' . $this->num($h) . ' re ' . $operator . "\n";
        $this->content .= $ops;
    }

    public function line(float $x1, float $y1, float $x2, float $y2, array $color, float $width = 0.6): void
    {
        $this->content .= $this->colorStroke($color) . $this->num($width) . " w\n"
            . $this->num($x1) . ' ' . $this->num($this->pageHeight - $y1) . ' m '
            . $this->num($x2) . ' ' . $this->num($this->pageHeight - $y2) . " l S\n";
    }

    public function textAt(float $x, float $y, string $text, string $font = 'F1', float $size = 10, array $color = self::COLOR_TEXT): void
    {
        if ($text === '') {
            return;
        }
        $this->content .= "BT\n"
            . $this->colorFill($color)
            . '/' . $font . ' ' . $this->num($size) . " Tf\n"
            . $this->num($x) . ' ' . $this->num($this->pageHeight - $y) . " Td\n"
            . '(' . self::escape(self::encode($text)) . ") Tj\nET\n";
    }

    private function textRunsAt(float $x, float $baseline, array $runs, float $size, array $color): void
    {
        $cursor = $x;
        foreach ($runs as $run) {
            $text = (string) $run['text'];
            if ($text === '') {
                continue;
            }
            $font = (string) ($run['font'] ?? 'F1');
            $runColor = (array) ($run['color'] ?? $color);
            $this->textAt($cursor, $baseline, $text, $font, $size, $runColor);
            $cursor += $this->textWidth($text, $font, $size);
        }
    }

    public function textWidth(string $text, string $font = 'F1', float $size = 10): float
    {
        $encoded = self::encode($text);
        $widths = self::widths($font);
        $total = 0.0;
        $length = strlen($encoded);
        for ($i = 0; $i < $length; $i++) {
            $total += $widths[ord($encoded[$i])] ?? 556;
        }
        return ($total * $size) / 1000;
    }

    /**
     * Greedy word wrap.
     *
     * @return string[]
     */
    public function wrap(string $text, float $maxWidth, string $font = 'F1', float $size = 10, int $maxLines = 0): array
    {
        $words = preg_split('/\s+/', trim(self::encode($text))) ?: [];
        $lines = [];
        $current = '';
        $currentWidth = 0.0;
        foreach ($words as $word) {
            if ($word === '') {
                continue;
            }
            $wordWidth = $this->textWidth($word, $font, $size);
            $candidate = $current === '' ? $wordWidth : $currentWidth + ($size * 0.3) + $wordWidth;
            if ($current !== '' && $candidate > $maxWidth) {
                $lines[] = $current;
                $current = $word;
                $currentWidth = $wordWidth;
            } else {
                $current = $current === '' ? $word : $current . ' ' . $word;
                $currentWidth = $candidate;
            }
        }
        if ($current !== '') {
            $lines[] = $current;
        }
        if ($lines === []) {
            $lines[] = '';
        }
        if ($maxLines > 0 && count($lines) > $maxLines) {
            $lines = array_slice($lines, 0, $maxLines);
            $last = $lines[$maxLines - 1];
            while ($this->textWidth($last . '...', $font, $size) > $maxWidth && mb_strlen($last) > 1) {
                $last = mb_substr($last, 0, -1);
            }
            $lines[$maxLines - 1] = $last . '...';
        }
        return $lines;
    }

    /** Wraps mixed-font runs into lines that fit $maxWidth. @return array<int, array<int, array>> */
    private function wrapRuns(array $runs, float $maxWidth, float $size): array
    {
        $separatorWidth = $size * 0.3;
        $words = [];
        foreach ($runs as $run) {
            $font = (string) ($run['font'] ?? 'F1');
            foreach (preg_split('/\s+/', trim((string) $run['text'])) ?: [] as $word) {
                if ($word === '') {
                    continue;
                }
                $words[] = [
                    'text' => $word,
                    'font' => $font,
                    'color' => $run['color'] ?? null,
                    'width' => $this->textWidth($word, $font, $size),
                ];
            }
        }
        if ($words === []) {
            return [[]];
        }

        $lines = [[]];
        $lineWidth = 0.0;
        foreach ($words as $word) {
            $candidate = $lineWidth === 0.0
                ? $word['width']
                : $lineWidth + $separatorWidth + $word['width'];
            if ($lineWidth > 0.0 && $candidate > $maxWidth) {
                $lines[] = [];
                $lineWidth = 0.0;
            }
            if ($lineWidth > 0.0) {
                $last = count($lines[count($lines) - 1]) - 1;
                if ($last >= 0) {
                    $lines[count($lines) - 1][$last]['text'] .= ' ';
                }
                $lineWidth += $separatorWidth;
            }
            $lines[count($lines) - 1][] = $word;
            $lineWidth += $word['width'];
        }
        return $lines;
    }

    public function paragraph(string $text, string $font = 'F1', float $size = 10, float $lineHeight = 13.0, array $color = self::COLOR_TEXT, bool $italic = false): void
    {
        $useFont = $italic ? 'F3' : $font;
        foreach ($this->wrap($text, $this->contentWidth, $useFont, $size) as $line) {
            $this->ensureSpace($lineHeight);
            $this->textAt($this->margin, $this->y + $size, $line, $useFont, $size, $color);
            $this->y += $lineHeight;
        }
    }

    public function emptyLine(string $text): void
    {
        $this->paragraph($text, 'F3', 9.5, 13, self::COLOR_MUTED, true);
    }

    public function sectionTitle(string $title): void
    {
        $this->ensureSpace(48);
        $this->y += 14;
        $this->textAt($this->margin, $this->y + 11, strtoupper($title), 'F2', 10.5, self::COLOR_BRAND);
        $lineY = $this->y + 17;
        $this->line($this->margin, $lineY, $this->margin + $this->contentWidth, $lineY, self::COLOR_BORDER, 0.8);
        $this->y += 30;
    }

    public function subTitle(string $title): void
    {
        $this->ensureSpace(30);
        $this->y += 8;
        $this->textAt($this->margin, $this->y + 9, $title, 'F2', 9.5, self::COLOR_TEXT);
        $lineY = $this->y + 14;
        $this->line($this->margin, $lineY, $this->margin + $this->contentWidth, $lineY, self::COLOR_BORDER, 0.6);
        $this->y += 22;
    }

    public function notice(string $text, array $fill, array $border, array $color): void
    {
        $lines = $this->wrap($text, $this->contentWidth - 20, 'F1', 9);
        $height = 12 + (count($lines) * 12);
        $this->ensureSpace($height + 6);
        $this->rect($this->margin, $this->y, $this->contentWidth, $height, $fill, $border);
        $offset = 0;
        foreach ($lines as $line) {
            $this->textAt($this->margin + 10, $this->y + 15 + $offset, $line, 'F1', 9, $color);
            $offset += 12;
        }
        $this->y += $height + 8;
    }

    public function fieldGrid(array $items, int $columns = 2): void
    {
        $gutter = 14.0;
        $colWidth = ($this->contentWidth - ($gutter * ($columns - 1))) / $columns;
        $x = $this->margin;
        $used = 0;
        $rowHeight = 0.0;

        foreach ($items as $item) {
            $label = (string) ($item['label'] ?? '');
            $value = (string) ($item['value'] ?? '');
            $span = max(1, min($columns, (int) ($item['span'] ?? 1)));
            $width = ($colWidth * $span) + ($gutter * ($span - 1));

            $lines = $this->wrap($value === '' ? '-' : $value, $width - 20, 'F1', 9.5, 3);
            $height = 8 + 9 + (count($lines) * 12) + 8;

            if ($used > 0 && $used + $span > $columns) {
                $this->y += $rowHeight + 6;
                $x = $this->margin;
                $used = 0;
                $rowHeight = 0.0;
            }
            if ($used === 0) {
                $this->ensureSpace($height);
            }
            $rowHeight = max($rowHeight, $height);

            $this->rect($x, $this->y, $width, $height, self::COLOR_SURFACE, self::COLOR_BORDER);
            $this->textAt($x + 10, $this->y + 16, strtoupper($label), 'F2', 7.2, self::COLOR_MUTED);
            $offset = 0;
            foreach ($lines as $line) {
                $this->textAt($x + 10, $this->y + 30 + $offset, $line, 'F1', 9.5, self::COLOR_TEXT);
                $offset += 12;
            }

            $used += $span;
            $x += $width + $gutter;
            if ($used >= $columns) {
                $this->y += $rowHeight + 6;
                $x = $this->margin;
                $used = 0;
                $rowHeight = 0.0;
            }
        }

        if ($used > 0) {
            $this->y += $rowHeight + 6;
        }
    }

    public function recordRow(array $fields, float $size = 9.5): void
    {
        $labels = [];
        $values = [];
        foreach ($fields as $label => $value) {
            $labels[] = (string) $label . ':';
            $values[] = ($value === null || $value === '') ? '-' : (string) $value;
        }
        $runs = [];
        foreach ($labels as $index => $labelRun) {
            if ($index > 0) {
                $runs[] = ['text' => '|', 'font' => 'F1', 'color' => self::COLOR_BORDER];
            }
            $runs[] = ['text' => $labelRun, 'font' => 'F2', 'color' => self::COLOR_BRAND];
            $runs[] = ['text' => $values[$index], 'font' => 'F1'];
        }
        $lines = $this->wrapRuns($runs, $this->contentWidth - 20, $size);
        $height = 12 + (count($lines) * ($size + 2.5)) + 10;
        $this->ensureSpace($height + 6);
        $this->rect($this->margin, $this->y, $this->contentWidth, $height, self::COLOR_SURFACE, self::COLOR_BORDER);
        $offset = 0;
        foreach ($lines as $line) {
            $this->textRunsAt($this->margin + 10, $this->y + 16 + $offset, $line, $size, self::COLOR_TEXT);
            $offset += $size + 2.5;
        }
        $this->y += $height + 6;
    }

    public function table(array $columns, array $rows, array $options = []): void
    {
        if ($columns === []) {
            return;
        }
        $fontSize = (float) ($options['font_size'] ?? 8.5);
        $headerFontSize = (float) ($options['header_font_size'] ?? 8.5);
        $padX = 5.0;
        $padY = 5.0;
        $lineHeight = $fontSize + 2.6;
        $headerHeight = 17.0;
        $borderColor = self::COLOR_BORDER;

        $weights = [];
        $totalWeight = 0.0;
        foreach ($columns as $column) {
            $weight = (float) ($column['width'] ?? 1);
            $weights[] = max(0.05, $weight);
            $totalWeight += max(0.05, $weight);
        }
        $widths = [];
        foreach ($weights as $weight) {
            $widths[] = ($this->contentWidth * $weight) / $totalWeight;
        }

        $headerTop = null;
        $wrapRows = [];
        foreach ($rows as $rowIndex => $row) {
            $cells = array_values((array) $row);
            $wrapRows[$rowIndex] = [];
            foreach ($widths as $columnIndex => $width) {
                $cell = $cells[$columnIndex] ?? '';
                $text = is_array($cell) ? (string) ($cell['text'] ?? '') : (string) $cell;
                $wrapRows[$rowIndex][$columnIndex] = $text === ''
                    ? []
                    : $this->wrap($text, $width - ($padX * 2), 'F1', $fontSize, 3);
            }
        }

        $drawHeader = function () use (
            $columns,
            $widths,
            $headerHeight,
            $headerFontSize,
            $padX,
            $padY,
            $borderColor
        ): void {
            $top = $this->y;
            $this->rect($this->margin, $top, $this->contentWidth, $headerHeight, self::COLOR_SURFACE, $borderColor);
            $x = $this->margin;
            foreach ($columns as $columnIndex => $column) {
                $label = (string) ($column['label'] ?? '');
                $align = (string) ($column['align'] ?? 'left');
                $this->textInCell($x, $top, $widths[$columnIndex], $headerHeight, $label, 'F2', $headerFontSize, $align, $padX, $padY);
                $x += $widths[$columnIndex];
            }
            $this->y = $top + $headerHeight;
        };

        $drawHeader();

        if ($rows === []) {
            $emptyText = (string) ($options['empty_text'] ?? 'No records found.');
            $height = 30.0;
            $this->rect($this->margin, $this->y, $this->contentWidth, $height, null, $borderColor);
            $this->textAt(
                $this->margin + ($this->contentWidth / 2) - ($this->textWidth($emptyText, 'F3', 9) / 2),
                $this->y + ($height / 2) + 3,
                $emptyText,
                'F3',
                9,
                self::COLOR_MUTED
            );
            $this->y += $height;
            return;
        }

        foreach ($rows as $rowIndex => $row) {
            $cells = array_values((array) $row);
            $lineCount = 1;
            foreach ($wrapRows[$rowIndex] as $lines) {
                $lineCount = max($lineCount, count($lines));
            }
            $rowHeight = $padY * 2 + ($lineCount * $lineHeight);

            if ($this->y + $rowHeight > $this->pageHeight - $this->margin - 18) {
                $this->beginPage();
                $this->textAt($this->margin, $this->y + 14, $this->titleText, 'F2', 12, self::COLOR_BRAND);
                $this->line(
                    $this->margin,
                    $this->y + 20,
                    $this->margin + $this->contentWidth,
                    $this->y + 20,
                    self::COLOR_BORDER,
                    0.8
                );
                $this->y += 34;
$this->ensureSpace($headerHeight + 24);
        $drawHeader();
                $headerTop = $this->y;
            }

            $stripe = $options['stripe'] ?? self::COLOR_SURFACE;
            $rowFill = (is_array($stripe) && ($rowIndex % 2) === 1) ? $stripe : null;
            if ($rowFill !== null) {
                $this->rect($this->margin, $this->y, $this->contentWidth, $rowHeight, $rowFill, null);
            }

            $x = $this->margin;
            foreach ($widths as $columnIndex => $width) {
                $cell = $cells[$columnIndex] ?? '';
                $isArray = is_array($cell);
                $text = $isArray ? (string) ($cell['text'] ?? '') : (string) $cell;
                $fill = $isArray && isset($cell['bg']) ? (array) $cell['bg'] : $rowFill;
                $color = $isArray && isset($cell['fg']) ? (array) $cell['fg'] : self::COLOR_TEXT;

                if ($fill !== null) {
                    $this->rect($x, $this->y, $width, $rowHeight, $fill, null);
                }
                $this->rect($x, $this->y, $width, $rowHeight, null, $borderColor);

                $align = (string) ($columns[$columnIndex]['align'] ?? 'left');
                $offset = 0;
                foreach ($wrapRows[$rowIndex][$columnIndex] ?? [] as $line) {
                    $this->textInCell(
                        $x,
                        $this->y + $offset,
                        $width,
                        $lineHeight,
                        $line,
                        'F1',
                        $fontSize,
                        $align,
                        $padX,
                        $padY,
                        $color
                    );
                    $offset += $lineHeight;
                }
                $x += $width;
            }
            $this->y += $rowHeight;
        }
        $this->y += 8;
    }

    private function textInCell(
        float $x,
        float $y,
        float $width,
        float $lineHeight,
        string $text,
        string $font,
        float $size,
        string $align,
        float $padX,
        float $padY,
        array $color = self::COLOR_TEXT
    ): void {
        if ($text === '') {
            return;
        }
        $textWidth = $this->textWidth($text, $font, $size);
        if ($align === 'right') {
            $textX = $x + $width - $padX - $textWidth;
        } elseif ($align === 'center') {
            $textX = $x + ($width / 2) - ($textWidth / 2);
        } else {
            $textX = $x + $padX;
        }
        $this->textAt($textX, $y + $padY + $size, $text, $font, $size, $color);
    }

public function profilePhotoBlock(string $photoPngBinary, string $caption = 'Employee Photo'): void
    {
        // Passport-style 3:4 box (60×80mm units) to match the web display frame.
        $boxWidth = 60.0;
        $boxHeight = 80.0;
        $this->ensureSpace($boxHeight + 25);
        $this->textAt($this->margin, $this->y + 9, $caption, 'F2', 9.5, self::COLOR_TEXT);
        $boxTop = $this->y + 15;
        $this->rect($this->margin, $boxTop, $boxWidth, $boxHeight, self::COLOR_SURFACE, self::COLOR_BORDER, 1.0);

        $imageKey = 'ImProfile';
        if ($photoPngBinary !== '' && $this->addPngImage($imageKey, $photoPngBinary)) {
            $image = $this->images[$imageKey];
            $imageWidth = (float) $image['w'];
            $imageHeight = (float) $image['h'];
            $scale = min(($boxWidth - 4) / $imageWidth, ($boxHeight - 4) / $imageHeight, 1);
            $drawWidth = $imageWidth * $scale;
            $drawHeight = $imageHeight * $scale;
            $this->drawImage(
                $imageKey,
                $this->margin + ($boxWidth - $drawWidth) / 2,
                $boxTop + ($boxHeight - $drawHeight) / 2,
                $drawWidth,
                $drawHeight
            );
        } else {
            $placeholder = 'No Photo';
            $this->textAt(
                $this->margin + ($boxWidth / 2) - ($this->textWidth($placeholder, 'F3', 8.5) / 2),
                $boxTop + ($boxHeight / 2) + 3,
                $placeholder,
                'F3',
                8.5,
                self::COLOR_MUTED
            );
        }
        $this->y = $boxTop + $boxHeight + 12;
    }

    public function signatureBlock(string $signaturePngBinary, string $initialText): void
    {
        $boxHeight = 80.0;
        $width = ($this->contentWidth - 16) / 2;
        $rightX = $this->margin + $width + 16;
        $this->ensureSpace($boxHeight + 40);

        $this->textAt($this->margin, $this->y + 9, 'Signature', 'F2', 9.5, self::COLOR_TEXT);
        $this->textAt($rightX, $this->y + 9, 'Initial', 'F2', 9.5, self::COLOR_TEXT);
        $boxTop = $this->y + 16;
        $this->rect($this->margin, $boxTop, $width, $boxHeight, self::COLOR_WHITE, self::COLOR_ACCENT, 1.1);
        $this->rect($rightX, $boxTop, $width, $boxHeight, self::COLOR_WHITE, self::COLOR_ACCENT, 1.1);

        $imageKey = 'ImSig';
        if (!$this->addPngImage($imageKey, $signaturePngBinary)) {
            $placeholder = 'No signature on file';
            $this->textAt(
                $this->margin + ($width / 2) - ($this->textWidth($placeholder, 'F3', 9) / 2),
                $boxTop + ($boxHeight / 2) + 3,
                $placeholder,
                'F3',
                9,
                self::COLOR_MUTED
            );
        } else {
            $image = $this->images[$imageKey];
            $imageWidth = (float) $image['w'];
            $imageHeight = (float) $image['h'];
            $scale = min(($width - 24) / $imageWidth, ($boxHeight - 14) / $imageHeight, 1);
            $drawWidth = $imageWidth * $scale;
            $drawHeight = $imageHeight * $scale;
            $this->drawImage(
                $imageKey,
                $this->margin + ($width - $drawWidth) / 2,
                $boxTop + ($boxHeight - $drawHeight) / 2,
                $drawWidth,
                $drawHeight
            );
        }

        $initial = $initialText !== '' ? $initialText : '-';
        $this->textAt(
            $rightX + ($width / 2) - ($this->textWidth($initial, 'F3', 24) / 2),
            $boxTop + ($boxHeight / 2) + 8,
            $initial,
            'F3',
            24,
            self::COLOR_BRAND
        );

        $this->y = $boxTop + $boxHeight + 10;
    }

    private function drawImage(string $key, float $x, float $y, float $w, float $h): void
    {
        $this->content .= "q\n"
            . $this->num($w) . ' 0 0 ' . $this->num($h) . ' '
            . $this->num($x) . ' ' . $this->num($this->pageHeight - $y - $h) . " cm\n"
            . '/' . $key . " Do\nQ\n";
    }

    public function addPngImage(string $key, string $binary): bool
    {
        if ($binary === '' || substr($binary, 0, 8) !== "\x89PNG\r\n\x1a\n") {
            return false;
        }
        $decoded = self::decodePng($binary);
        if ($decoded === null) {
            return false;
        }
        [$width, $height, $rgb] = $decoded;
        if ($width < 1 || $height < 1) {
            return false;
        }

        $step = (int) max(1, ceil(max($width, $height) / self::MAX_SIDE));
        if ($step > 1) {
            $newWidth = (int) ceil($width / $step);
            $newHeight = (int) ceil($height / $step);
            $scaled = '';
            for ($y = 0; $y < $newHeight; $y++) {
                $rowOffset = min($height - 1, $y * $step) * $width * 3;
                for ($x = 0; $x < $newWidth; $x++) {
                    $pixelOffset = $rowOffset + (min($width - 1, $x * $step) * 3);
                    $scaled .= substr($rgb, $pixelOffset, 3);
                }
            }
            $rgb = $scaled;
            $width = $newWidth;
            $height = $newHeight;
        }

        if ($width < 1 || $height < 1 || $rgb === '') {
            return false;
        }
        $this->images[$key] = ['w' => $width, 'h' => $height, 'data' => (string) gzcompress($rgb, 9)];
        return true;
    }

    /**
     * @return array{0: int, 1: int, 2: string}|null
     */
    public static function decodePng(string $binary): ?array
    {
        $offset = 8;
        $length = strlen($binary);
        $header = null;
        $palette = '';
        $alphaPalette = '';
        $data = '';
        while ($offset + 8 <= $length) {
            $chunkLength = (int) (unpack('N', substr($binary, $offset, 4))[1] ?? 0);
            $type = substr($binary, $offset + 4, 4);
            $chunkData = substr($binary, $offset + 8, $chunkLength);
            $offset += 12 + $chunkLength;
            if ($type === 'IHDR') {
                $header = unpack('Nwidth/Nheight/Cdepth/Ccolor/Ccompression/Cfilter/Cinterlace', $chunkData);
            } elseif ($type === 'PLTE') {
                $palette = $chunkData;
            } elseif ($type === 'tRNS') {
                $alphaPalette = $chunkData;
            } elseif ($type === 'IDAT') {
                $data .= $chunkData;
            } elseif ($type === 'IEND') {
                break;
            }
        }
        if ($header === false || $header === null || $data === '') {
            return null;
        }
        if ((int) $header['interlace'] !== 0) {
            return null;
        }
        $bitDepth = (int) $header['depth'];
        if ($bitDepth !== 8 && $bitDepth !== 16) {
            return null;
        }
        $colorType = (int) $header['color'];
        $channels = [0 => 1, 2 => 3, 3 => 1, 4 => 2, 6 => 4][$colorType] ?? 0;
        if ($channels === 0) {
            return null;
        }

        $width = (int) $header['width'];
        $height = (int) $header['height'];
        if ($width < 1 || $height < 1 || $width * $height > self::MAX_PIXELS) {
            return null;
        }
        $raw = @gzuncompress($data);
        if ($raw === false) {
            return null;
        }

        $byteStep = $bitDepth === 16 ? 2 : 1;
        $bpp = $channels * $byteStep;
        $stride = $width * $bpp;
        $previous = str_repeat("\x00", $stride);
        $lines = [];
        $position = 0;
        $rawLength = strlen($raw);
        for ($y = 0; $y < $height; $y++) {
            if ($position >= $rawLength) {
                return null;
            }
            $filter = ord($raw[$position]);
            $line = self::unfilter(substr($raw, $position + 1, $stride), $previous, $bpp, $filter);
            $lines[] = $line;
            $previous = $line;
            $position += 1 + $stride;
        }

        $rgb = '';
        foreach ($lines as $line) {
            for ($x = 0; $x < $width; $x++) {
                $base = $x * $bpp;
                if ($colorType === 0) {
                    $gray = ord($line[$base]);
                    $rgb .= chr($gray) . chr($gray) . chr($gray);
                } elseif ($colorType === 2) {
                    $rgb .= $line[$base] . $line[$base + $byteStep] . $line[$base + (2 * $byteStep)];
                } elseif ($colorType === 3) {
                    $index = ord($line[$base]) * 3;
                    if ($index + 2 >= strlen($palette)) {
                        $rgb .= "\xFF\xFF\xFF";
                    } else {
                        $alpha = $index < strlen($alphaPalette) ? ord($alphaPalette[$index]) : 255;
                        $rgb .= self::blend(
                            ord($palette[$index]),
                            ord($palette[$index + 1]),
                            ord($palette[$index + 2]),
                            $alpha
                        );
                    }
                } elseif ($colorType === 4) {
                    $gray = ord($line[$base]);
                    $rgb .= self::blend($gray, $gray, $gray, ord($line[$base + $byteStep]));
                } else {
                    $rgb .= self::blend(
                        ord($line[$base]),
                        ord($line[$base + $byteStep]),
                        ord($line[$base + (2 * $byteStep)]),
                        ord($line[$base + (3 * $byteStep)])
                    );
                }
            }
        }
        return [$width, $height, $rgb];
    }

    private static function unfilter(string $line, string $previous, int $bpp, int $filter): string
    {
        if ($filter === 0) {
            return $line;
        }
        $length = strlen($line);
        $out = '';
        for ($i = 0; $i < $length; $i++) {
            $value = ord($line[$i]);
            $left = $i >= $bpp ? ord($out[$i - $bpp]) : 0;
            $up = ord($previous[$i]);
            $upLeft = $i >= $bpp ? ord($previous[$i - $bpp]) : 0;
            switch ($filter) {
                case 1:
                    $value += $left;
                    break;
                case 2:
                    $value += $up;
                    break;
                case 3:
                    $value += intdiv($left + $up, 2);
                    break;
                case 4:
                    $p = $left + $up - $upLeft;
                    $pa = abs($p - $left);
                    $pb = abs($p - $up);
                    $pc = abs($p - $upLeft);
                    $value += ($pa <= $pb && $pa <= $pc) ? $left : ($pb <= $pc ? $up : $upLeft);
                    break;
                default:
                    break;
            }
            $out .= chr($value & 0xFF);
        }
        return $out;
    }

    private static function blend(int $r, int $g, int $b, int $alpha): string
    {
        $alpha = max(0, min(255, $alpha));
        if ($alpha >= 255) {
            return chr($r) . chr($g) . chr($b);
        }
        $mix = static fn (int $value): int => (int) round(($value * $alpha) + (255 * (255 - $alpha)) / 255);
        return chr(max(0, min(255, $mix($r)))) . chr(max(0, min(255, $mix($g)))) . chr(max(0, min(255, $mix($b))));
    }

    public function render(): string
    {
        $this->beginPage();
        if ($this->pages === []) {
            $this->pages[] = ['content' => '', 'images' => []];
        }

        $catalogId = 1;
        $pagesId = 2;
        $nextId = 3;
        $fontIds = [];
        foreach (array_keys(self::FONTS) as $key) {
            $fontIds[$key] = $nextId++;
        }
        $pageIds = [];
        foreach ($this->pages as $index => $page) {
            $pageIds[$index] = $nextId++;
        }

        $objects = [];
        $objects[$catalogId] = "<< /Type /Catalog /Pages {$pagesId} 0 R >>";
        $kids = [];
        foreach ($pageIds as $pageId) {
            $kids[] = $pageId . ' 0 R';
        }
        $objects[$pagesId] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($this->pages) . ' >>';

        foreach (self::FONTS as $key => $baseFont) {
            $objects[$fontIds[$key]] = "<< /Type /Font /Subtype /Type1 /BaseFont /{$baseFont} /Encoding /WinAnsiEncoding >>";
        }

        foreach ($this->pages as $index => $page) {
            $xobjects = [];
            foreach ($page['images'] as $key => $image) {
                $imageId = $nextId++;
                $xobjects[$key] = '/' . $key . ' ' . $imageId . ' 0 R';
                $objects[$imageId] = '<< /Type /XObject /Subtype /Image /Width ' . $image['w']
                    . ' /Height ' . $image['h']
                    . ' /ColorSpace /DeviceRGB /BitsPerComponent 8'
                    . ' /Filter /FlateDecode /Length ' . strlen($image['data']) . " >>\nstream\n"
                    . $image['data'] . "\nendstream";
            }
            $fontResources = [];
            foreach ($fontIds as $key => $fontId) {
                $fontResources[] = '/' . $key . ' ' . $fontId . ' 0 R';
            }
            $resources = '<< /Font << ' . implode(' ', $fontResources) . ' >>';
            if ($xobjects !== []) {
                $resources .= ' /XObject << ' . implode(' ', $xobjects) . ' >>';
            }
            $resources .= ' >>';

            $ops = $page['content'];
            if ($this->footerText !== '') {
                $ops .= $this->footerOps($index + 1, count($this->pages));
            }
            $contentId = $nextId++;
            $objects[$contentId] = '<< /Length ' . strlen($ops) . " >>\nstream\n" . $ops . "\nendstream";
            $objects[$pageIds[$index]] = '<< /Type /Page /Parent ' . $pagesId . ' 0 R'
                . ' /MediaBox [0 0 ' . $this->num($this->pageWidth) . ' ' . $this->num($this->pageHeight) . ']'
                . ' /Resources ' . $resources
                . ' /Contents ' . $contentId . ' 0 R >>';
        }

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $maxId = max(array_keys($objects));
        $offsets = [];
        for ($id = 1; $id <= $maxId; $id++) {
            $offsets[$id] = strlen($pdf);
            $pdf .= $id . " 0 obj\n" . ($objects[$id] ?? "<< >>") . "\nendobj\n";
        }

        $xrefOffset = strlen($pdf);
        $pdf .= 'xref' . "\n" . '0 ' . ($maxId + 1) . "\n0000000000 65535 f \n";
        for ($id = 1; $id <= $maxId; $id++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$id]);
        }
        $pdf .= "trailer\n<< /Size " . ($maxId + 1) . ' /Root ' . $catalogId . " 0 R >>\n"
            . "startxref\n" . $xrefOffset . "\n%%EOF\n";
        return $pdf;
    }

    private function footerOps(int $page, int $pageCount): string
    {
        $ruleY = $this->pageHeight - $this->margin;
        $baseline = $ruleY + 13;
        $ops = $this->colorStroke(self::COLOR_BORDER) . "0.5 w\n"
            . $this->num($this->margin) . ' ' . $this->num($ruleY) . ' m '
            . $this->num($this->margin + $this->contentWidth) . ' ' . $this->num($ruleY) . " l S\n";
        $ops .= "BT\n" . $this->colorFill(self::COLOR_MUTED) . "/F1 8 Tf\n"
            . $this->num($this->margin) . ' ' . $this->num($baseline) . " Td\n"
            . '(' . self::escape(self::encode($this->footerText)) . ") Tj\nET\n";
        $right = 'Page ' . $page . ' of ' . $pageCount;
        $ops .= "BT\n" . $this->colorFill(self::COLOR_MUTED) . "/F1 8 Tf\n"
            . $this->num($this->margin + $this->contentWidth - $this->textWidth($right, 'F1', 8)) . ' '
            . $this->num($baseline) . " Td\n"
            . '(' . self::escape(self::encode($right)) . ") Tj\nET\n";
        return $ops;
    }


    private function colorFill(array $rgb): string
    {
        return $this->num($rgb[0]) . ' ' . $this->num($rgb[1]) . ' ' . $this->num($rgb[2]) . " rg\n";
    }

    private function colorStroke(array $rgb): string
    {
        return $this->num($rgb[0]) . ' ' . $this->num($rgb[1]) . ' ' . $this->num($rgb[2]) . " RG\n";
    }

    private function num(float $value): string
    {
        $rounded = round($value, 2);
        return (string) ($rounded === floor($rounded)
            ? (int) $rounded
            : number_format($rounded, 2, '.', ''));
    }

    private static function encode(string $text): string
    {
        if (function_exists('mb_convert_encoding')) {
            $converted = @mb_convert_encoding($text, 'Windows-1252', 'UTF-8');
            if (is_string($converted)) {
                return (string) preg_replace('/[\x80-\xFF]/', '?', $converted);
            }
        }
        return (string) preg_replace('/[\x80-\xFF]/', '?', $text);
    }

    private static function escape(string $text): string
    {
        return str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', '', ''], $text);
    }

    private static function widths(string $font): array
    {
        static $cache = [];
        $key = $font === 'F2' ? 'bold' : 'regular';
        if (isset($cache[$key])) {
            return $cache[$key];
        }
        $regular = [
            32 => 278, 33 => 278, 34 => 355, 35 => 556, 36 => 556, 37 => 889, 38 => 667, 39 => 191,
            40 => 333, 41 => 333, 42 => 389, 43 => 584, 44 => 278, 45 => 333, 46 => 278, 47 => 278,
            58 => 278, 59 => 278, 60 => 584, 61 => 584, 62 => 584, 63 => 556, 64 => 1015,
            65 => 667, 66 => 667, 67 => 722, 68 => 722, 69 => 667, 70 => 611, 71 => 778, 72 => 722,
            73 => 278, 74 => 500, 75 => 667, 76 => 556, 77 => 833, 78 => 722, 79 => 778, 80 => 667,
            81 => 778, 82 => 722, 83 => 667, 84 => 611, 85 => 722, 86 => 667, 87 => 944, 88 => 667,
            89 => 667, 90 => 611,
            91 => 278, 92 => 278, 93 => 278, 94 => 469, 95 => 556, 96 => 333,
            97 => 556, 98 => 556, 99 => 500, 100 => 556, 101 => 556, 102 => 278, 103 => 556, 104 => 556,
            105 => 222, 106 => 222, 107 => 500, 108 => 222, 109 => 833, 110 => 556, 111 => 556, 112 => 556,
            113 => 556, 114 => 333, 115 => 500, 116 => 278, 117 => 556, 118 => 500, 119 => 722, 120 => 500,
            121 => 500, 122 => 500,
            123 => 334, 124 => 260, 125 => 334, 126 => 584,
        ];
        $bold = [
            32 => 278, 33 => 333, 34 => 474, 35 => 556, 36 => 556, 37 => 889, 38 => 722, 39 => 238,
            40 => 333, 41 => 333, 42 => 389, 43 => 584, 44 => 278, 45 => 333, 46 => 278, 47 => 278,
            58 => 333, 59 => 333, 60 => 584, 61 => 584, 62 => 584, 63 => 611, 64 => 975,
            65 => 722, 66 => 722, 67 => 722, 68 => 722, 69 => 667, 70 => 611, 71 => 778, 72 => 722,
            73 => 278, 74 => 556, 75 => 722, 76 => 611, 77 => 833, 78 => 722, 79 => 778, 80 => 667,
            81 => 778, 82 => 722, 83 => 667, 84 => 611, 85 => 722, 86 => 667, 87 => 944, 88 => 667,
            89 => 667, 90 => 611,
            91 => 333, 92 => 278, 93 => 333, 94 => 584, 95 => 556, 96 => 333,
            97 => 556, 98 => 611, 99 => 556, 100 => 611, 101 => 556, 102 => 333, 103 => 611, 104 => 611,
            105 => 278, 106 => 278, 107 => 556, 108 => 278, 109 => 889, 110 => 611, 111 => 611, 112 => 611,
            113 => 611, 114 => 389, 115 => 556, 116 => 333, 117 => 611, 118 => 556, 119 => 778, 120 => 556,
            121 => 556, 122 => 500,
            123 => 389, 124 => 280, 125 => 389, 126 => 584,
        ];
        $base = $key === 'bold' ? $bold : $regular;
        for ($digit = 48; $digit <= 57; $digit++) {
            $base[$digit] = 556;
        }
        $cache[$key] = $base;
        return $base;
    }
}
