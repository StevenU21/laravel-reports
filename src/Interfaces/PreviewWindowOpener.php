<?php

namespace Deifhelt\LaravelReports\Interfaces;

interface PreviewWindowOpener
{
    /**
     * Open a PDF preview window.
     *
     * @param  array<string, mixed>  $params
     */
    public function openPdfWindow(string $route, array $params, string $title): void;
}
