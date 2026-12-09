<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use PhpOffice\PhpWord\IOFactory;
use App\Models\WordRecord;

class ImportWordDocument extends Command
{
    protected $signature = 'word:import {path : Full path to the .docx file}';
    protected $description = 'Parse a Word document and store its data in the Supabase database';

    public function handle()
    {
        $path = $this->argument('path');

        if (!file_exists($path)) {
            $this->error("File not found at {$path}");
            return 1;
        }

        // -------------------------------------------------
        // 1️ Load the document with PHPWord
        // -------------------------------------------------
        $phpWord = IOFactory::load($path, 'Word2007');

        // -------------------------------------------------
        // 2️ Extract plain text (paragraphs + simple tables)
        // -------------------------------------------------
        $lines = [];

        foreach ($phpWord->getSections() as $section) {
            foreach ($section->getElements() as $element) {
                // Paragraphs have getText()
                if (method_exists($element, 'getText')) {
                    $txt = trim($element->getText());
                    if ($txt !== '') {
                        $lines[] = $txt;
                    }
                }

                // Simple tables – flatten each cell as a line
                if (method_exists($element, 'getRows')) {
                    foreach ($element->getRows() as $row) {
                        $cellTexts = [];
                        foreach ($row->getCells() as $cell) {
                            $cellContent = '';
                            foreach ($cell->getElements() as $cellEl) {
                                if (method_exists($cellEl, 'getText')) {
                                    $cellContent .= $cellEl->getText() . ' ';
                                }
                            }
                            $cellTexts[] = trim($cellContent);
                        }
                        // Join cells with a pipe for readability
                        $lines[] = implode(' | ', $cellTexts);
                    }
                }
            }
        }

        // -------------------------------------------------
        // 3️ Map to columns (customise as needed)
        // -------------------------------------------------
        $title   = $lines[0] ?? null;
        $author  = $lines[1] ?? null;
        $body    = implode("\n", array_slice($lines, 2));

        $payload = [
            'raw_content' => $body,
            // Add more structured parsing here if required
        ];

        // -------------------------------------------------
        // 4️ Store the record
        // -------------------------------------------------
        WordRecord::create([
            'title'   => $title,
            'author'  => $author,
            'payload' => $payload,
        ]);

        $this->info('Word document imported successfully.');
        return 0;
    }
}
