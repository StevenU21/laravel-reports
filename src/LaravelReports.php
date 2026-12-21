<?php

namespace Deifhelt\LaravelReports;

use Deifhelt\LaravelReports\Exceptions\ReportException;
use Deifhelt\LaravelReports\Interfaces\PdfRenderer;
use Deifhelt\LaravelReports\Interfaces\ReportDefinition;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;

class LaravelReports
{
    public function __construct(private readonly PdfRenderer $pdfRenderer) {}

    /**
     * Process a report request (Stream or Download).
     *
     * @param  string  $title  Optional title (used mostly for metadata or window title in other contexts)
     *
     * @throws ReportException
     */
    public function process(ReportDefinition $report, Request $request, string $title = 'Report'): Response
    {
        $type = $this->wantsStream($request) ? 'stream' : 'download';

        return $this->renderReport($report, $request, $type, $title);
    }

    /**
     * Validate the query result size.
     *
     * @throws ReportException
     */
    public function validateQuery(mixed $query): void
    {
        $count = 0;

        if ($query === null) {
            $count = 0;
        } elseif (
            $query instanceof Builder ||
            $query instanceof \Illuminate\Database\Query\Builder ||
            $query instanceof Relation
        ) {
            $baseQuery = clone $query->toBase();
            $queryLimit = $baseQuery->limit;
            $queryOffset = $baseQuery->offset ?? 0;

            try {
                $count = $baseQuery->getCountForPagination();
            } catch (\Throwable) {
                $count = (clone $query)->count();
            }

            if ($queryLimit !== null) {
                $count = max(0, min($count - (int) $queryOffset, (int) $queryLimit));
            }
        } elseif ($query instanceof \Countable || is_array($query)) {
            $count = count($query);
        } elseif (is_object($query) && method_exists($query, 'count')) {
            $count = (int) $query->count();
        } else {
            // Non-null single object/model/scalar (e.g. a single Eloquent Model)
            $count = 1;
        }

        if ($count === 0) {
            throw new ReportException(
                'No data available to generate the report with the selected filters.'
            );
        }

        $limit = (int) config('reports.limit', 1000);

        if ($limit > 0 && $count > $limit) {
            throw new ReportException(
                'The report exceeds the allowed limit of '.number_format($limit).' records. Please apply more filters.'
            );
        }
    }

    /**
     * Stream the PDF to the browser.
     *
     * @throws ReportException
     */
    public function stream(ReportDefinition $definition, Request $request, string $title = 'Report'): Response
    {
        return $this->renderReport($definition, $request, 'stream', $title);
    }

    /**
     * Download the PDF.
     *
     * @throws ReportException
     */
    public function download(ReportDefinition $definition, Request $request, string $title = 'Report'): Response
    {
        return $this->renderReport($definition, $request, 'download', $title);
    }

    /**
     * Determine whether the request asks for inline streaming.
     */
    protected function wantsStream(Request $request): bool
    {
        return $request->boolean('preview') || $request->boolean('stream');
    }

    /**
     * Execute query, validate limits when enabled, and render the PDF response.
     *
     * @throws ReportException
     */
    protected function renderReport(
        ReportDefinition $definition,
        Request $request,
        string $type,
        string $title = 'Report'
    ): Response {
        $query = $definition->query($request);

        if ($definition->shouldValidateLimit()) {
            $this->validateQuery($query);
        }

        return $this->generatePdfResponse($definition, $request, $type, $query, $title);
    }

    /**
     * Internal method to generate PDF response.
     */
    protected function generatePdfResponse(
        ReportDefinition $definition,
        Request $request,
        string $type,
        mixed $query = null,
        string $title = 'Report'
    ): Response {
        $query = $query ?? $definition->query($request);

        $data = $query;
        if (
            $query instanceof Builder ||
            $query instanceof \Illuminate\Database\Query\Builder ||
            $query instanceof Relation
        ) {
            $data = $query->get();
        }

        $viewData = [
            'data' => $data,
            // Only pass query-string filters to avoid leaking body/file inputs into the PDF
            'filters' => $request->query(),
            'title' => $title,
        ];

        $collectionData = $this->normalizeToCollection($data);

        // Add summary if exists
        if (method_exists($definition, 'summary')) {
            $viewData['summary'] = $definition->summary($collectionData);
            $viewData['totals'] = $viewData['summary'];
        }

        // Add extra view data
        if (method_exists($definition, 'viewData')) {
            $viewData = array_merge($viewData, $definition->viewData($collectionData));
        } else {
            // Default trait might handle this, but if not using trait:
            $viewData['data'] = $data;
        }

        // Handle extraData from definition
        if (method_exists($definition, 'extraData')) {
            $viewData = array_merge($viewData, $definition->extraData($request));
        }

        $paper = 'letter';
        if (method_exists($definition, 'paper')) {
            $paper = $definition->paper();
        }

        $orientation = 'portrait';
        if (method_exists($definition, 'orientation')) {
            $orientation = $definition->orientation();
        }

        $filename = $this->sanitizeFilename($definition->filename());

        return $type === 'stream'
            ? $this->pdfRenderer->stream($definition->view(), $viewData, $paper, $orientation, $filename)
            : $this->pdfRenderer->download($definition->view(), $viewData, $paper, $orientation, $filename);
    }

    /**
     * Normalize report data into a Collection without double-wrapping arrays or nulls.
     */
    protected function normalizeToCollection(mixed $data): Collection
    {
        if ($data instanceof Collection) {
            return $data;
        }

        if ($data === null) {
            return collect();
        }

        if (is_array($data)) {
            return collect($data);
        }

        return collect([$data]);
    }

    /**
     * Strip header-breaking and path-separator characters from download filenames.
     */
    protected function sanitizeFilename(string $filename): string
    {
        $sanitized = str_replace(["\r", "\n", "\0", '/', '\\', '"'], '', trim($filename));

        return $sanitized !== '' ? $sanitized : 'report.pdf';
    }
}
