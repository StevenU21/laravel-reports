<?php

namespace Deifhelt\LaravelReports;

use Deifhelt\LaravelReports\Exceptions\EmptyReportException;
use Deifhelt\LaravelReports\Exceptions\ReportException;
use Deifhelt\LaravelReports\Exceptions\ReportLimitExceededException;
use Deifhelt\LaravelReports\Interfaces\PdfRenderer;
use Deifhelt\LaravelReports\Interfaces\RawPdfRenderer;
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
     * @throws EmptyReportException
     * @throws ReportLimitExceededException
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
            $baseQuery = $query instanceof \Illuminate\Database\Query\Builder
                ? clone $query
                : clone $query->toBase();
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
            throw new EmptyReportException(
                'No data available to generate the report with the selected filters.'
            );
        }

        $rawLimit = config('reports.limit', 1000);
        $limit = is_numeric($rawLimit) ? (int) $rawLimit : 0;

        if ($limit > 0 && $count > $limit) {
            throw new ReportLimitExceededException(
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
     * Render the PDF and return its raw binary contents (useful for Mail, Storage, or Jobs).
     *
     * @throws ReportException
     */
    public function output(ReportDefinition $definition, ?Request $request = null, string $title = 'Report'): string
    {
        if (! $this->pdfRenderer instanceof RawPdfRenderer) {
            throw new ReportException(
                sprintf('The configured PdfRenderer (%s) must implement %s to support output().', $this->pdfRenderer::class, RawPdfRenderer::class)
            );
        }

        $request ??= new Request;
        $query = $definition->query($request);

        if ($definition->shouldValidateLimit()) {
            $this->validateQuery($query);
        }

        $payload = $this->prepareRenderPayload($definition, $request, $query, $title);

        return $this->pdfRenderer->output(
            $payload['view'],
            $payload['data'],
            $payload['paper'],
            $payload['orientation']
        );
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
        $payload = $this->prepareRenderPayload($definition, $request, $query, $title);

        return $type === 'stream'
            ? $this->pdfRenderer->stream($payload['view'], $payload['data'], $payload['paper'], $payload['orientation'], $payload['filename'])
            : $this->pdfRenderer->download($payload['view'], $payload['data'], $payload['paper'], $payload['orientation'], $payload['filename']);
    }

    /**
     * Prepare view payload, paper settings, and sanitized filename for rendering.
     *
     * @return array{view: string, data: array<string, mixed>, paper: string|array<int, float|int>, orientation: string, filename: string}
     */
    protected function prepareRenderPayload(
        ReportDefinition $definition,
        Request $request,
        mixed $query = null,
        string $title = 'Report'
    ): array {
        $query = $query ?? $definition->query($request);

        $data = $query;
        if (
            $query instanceof Builder ||
            $query instanceof \Illuminate\Database\Query\Builder ||
            $query instanceof Relation
        ) {
            $data = $query->get();
        }

        /** @var array<string, mixed> $viewData */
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
            $extraViewData = $definition->viewData($collectionData);
            if (is_array($extraViewData)) {
                $viewData = array_merge($viewData, $extraViewData);
            }
        } else {
            // Default trait might handle this, but if not using trait:
            $viewData['data'] = $data;
        }

        // Handle extraData from definition
        if (method_exists($definition, 'extraData')) {
            $extraData = $definition->extraData($request);
            if (is_array($extraData)) {
                $viewData = array_merge($viewData, $extraData);
            }
        }

        $paper = 'letter';
        if (method_exists($definition, 'paper')) {
            $candidatePaper = $definition->paper();
            if (is_string($candidatePaper) || is_array($candidatePaper)) {
                $paper = $candidatePaper;
            }
        }

        $orientation = 'portrait';
        if (method_exists($definition, 'orientation')) {
            $candidateOrientation = $definition->orientation();
            if (is_string($candidateOrientation)) {
                $orientation = $candidateOrientation;
            }
        }

        return [
            'view' => $definition->view(),
            'data' => $viewData,
            'paper' => $paper,
            'orientation' => $orientation,
            'filename' => $this->sanitizeFilename($definition->filename()),
        ];
    }

    /**
     * Normalize report data into a Collection without double-wrapping arrays or nulls.
     *
     * @return Collection<array-key, mixed>
     */
    protected function normalizeToCollection(mixed $data): Collection
    {
        if ($data instanceof Collection) {
            return $data;
        }

        if ($data === null) {
            return new Collection;
        }

        if (is_array($data)) {
            return new Collection($data);
        }

        return new Collection([$data]);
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
