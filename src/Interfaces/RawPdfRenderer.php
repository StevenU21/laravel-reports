<?php

namespace Deifhelt\LaravelReports\Interfaces;

interface RawPdfRenderer extends PdfRenderer
{
    /**
     * Render a PDF and return the raw binary contents.
     *
     * @param  array<string, mixed>  $data
     * @param  string|array<int, float|int>  $paper
     */
    public function output(
        string $view,
        array $data,
        string|array $paper,
        string $orientation
    ): string;
}
