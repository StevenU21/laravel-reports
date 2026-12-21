<?php

namespace Deifhelt\LaravelReports\Interfaces;

use Symfony\Component\HttpFoundation\Response;

interface PdfRenderer
{
    /**
     * Render and stream a PDF to the browser.
     *
     * @param  array<string, mixed>  $data
     * @param  string|array<int, float|int>  $paper
     */
    public function stream(
        string $view,
        array $data,
        string|array $paper,
        string $orientation,
        string $filename
    ): Response;

    /**
     * Render and download a PDF.
     *
     * @param  array<string, mixed>  $data
     * @param  string|array<int, float|int>  $paper
     */
    public function download(
        string $view,
        array $data,
        string|array $paper,
        string $orientation,
        string $filename
    ): Response;
}
