<?php

use Deifhelt\LaravelReports\Exceptions\EmptyReportException;
use Deifhelt\LaravelReports\Exceptions\ReportException;
use Deifhelt\LaravelReports\Exceptions\ReportLimitExceededException;
use Deifhelt\LaravelReports\Interfaces\PdfRenderer;
use Deifhelt\LaravelReports\Interfaces\RawPdfRenderer;
use Deifhelt\LaravelReports\Interfaces\ReportDefinition;
use Deifhelt\LaravelReports\LaravelReports;
use Deifhelt\LaravelReports\Traits\DefaultReportConfiguration;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;

/**
 * Helper class for testing
 */
class TestReport implements ReportDefinition
{
    use DefaultReportConfiguration;

    public $data = ['item1', 'item2'];

    public $shouldValidate = false;

    public function query(Request $request)
    {
        return collect($this->data);
    }

    public function view(): string
    {
        return 'test-view';
    }

    public function filename(): string
    {
        return 'test.pdf';
    }

    public function shouldValidateLimit(): bool
    {
        return $this->shouldValidate;
    }
}

class TestReportWithExtras extends TestReport
{
    public function viewData(Collection $data): array
    {
        return ['extra' => 'value'];
    }

    public function summary(Collection $data): array
    {
        return ['total' => $data->count()];
    }

    public function paper(): string|array
    {
        return 'a4';
    }

    public function orientation(): string
    {
        return 'landscape';
    }
}

$pdfRenderer = null;

beforeEach(function () use (&$pdfRenderer) {
    $pdfRenderer = Mockery::mock(PdfRenderer::class);

    $pdfRenderer->shouldReceive('download')->andReturn(new Response('downloaded'))->byDefault();
    $pdfRenderer->shouldReceive('stream')->andReturn(new Response('streamed'))->byDefault();
});

it('can download a report by default', function () use (&$pdfRenderer) {
    $manager = new LaravelReports($pdfRenderer);
    $report = new TestReport;
    $request = Request::create('/report', 'GET');

    $pdfRenderer->shouldReceive('download')
        ->with(
            'test-view',
            Mockery::on(function (array $data) {
                return isset($data['data']) && count($data['data']) === 2;
            }),
            Mockery::any(),
            Mockery::any(),
            'test.pdf'
        )
        ->once()
        ->andReturn(new Response('downloaded'));

    $response = $manager->process($report, $request);

    expect($response->getContent())->toBe('downloaded');
});

it('can stream a report when requested', function () use (&$pdfRenderer) {
    $manager = new LaravelReports($pdfRenderer);
    $report = new TestReport;
    $request = Request::create('/report', 'GET', ['preview' => true]);

    $pdfRenderer->shouldReceive('stream')
        ->with('test-view', Mockery::any(), Mockery::any(), Mockery::any(), 'test.pdf')
        ->once()
        ->andReturn(new Response('streamed'));

    $response = $manager->process($report, $request);

    expect($response->getContent())->toBe('streamed');
});

it('validates empty data throws exception', function () use (&$pdfRenderer) {
    $manager = new LaravelReports($pdfRenderer);
    $report = new class extends TestReport
    {
        public $shouldValidate = true;

        public function query(Request $request)
        {
            return collect([]);
        }
    };
    $request = Request::create('/report', 'GET');

    $manager->process($report, $request);

})->throws(ReportException::class, 'No data available');

it('validates max records throws exception', function () use (&$pdfRenderer) {
    $manager = new LaravelReports($pdfRenderer);
    $report = new class extends TestReport
    {
        public $shouldValidate = true;

        public function query(Request $request)
        {
            // Return more than 1000 items
            return collect(range(1, 1001));
        }
    };
    $request = Request::create('/report', 'GET');

    $manager->process($report, $request);

})->throws(ReportException::class, 'exceeds the allowed limit');

it('passes validation with correct data count', function () use (&$pdfRenderer) {
    $manager = new LaravelReports($pdfRenderer);
    $report = new class extends TestReport
    {
        public $shouldValidate = true;

        public function query(Request $request)
        {
            return collect(range(1, 10));
        }
    };
    $request = Request::create('/report', 'GET');

    // Should not throw
    $pdfRenderer->shouldReceive('download');
    $manager->process($report, $request);

    expect(true)->toBeTrue();
});

it('merges view data and configuration correctly', function () use (&$pdfRenderer) {
    $manager = new LaravelReports($pdfRenderer);
    $report = new TestReportWithExtras;
    $request = Request::create('/report', 'GET');

    $pdfRenderer->shouldReceive('download')
        ->with(
            'test-view',
            Mockery::on(function (array $data) {
                return $data['extra'] === 'value'
                    && $data['summary']['total'] === 2
                    && $data['totals']['total'] === 2;
            }),
            'a4',
            'landscape',
            'test.pdf'
        )
        ->once();

    $manager->process($report, $request);
});

it('respects configured max records limit', function () use (&$pdfRenderer) {
    config(['reports.limit' => 50]);

    $manager = new LaravelReports($pdfRenderer);
    $report = new class extends TestReport
    {
        public $shouldValidate = true;

        public function query(Request $request)
        {
            // Return 51 items (more than configured 50)
            return collect(range(1, 51));
        }
    };
    $request = Request::create('/report', 'GET');

    $manager->process($report, $request);

})->throws(ReportException::class, 'exceeds the allowed limit of 50 records');

it('allows increasing max records limit', function () use (&$pdfRenderer) {
    config(['reports.limit' => 2000]);

    $manager = new LaravelReports($pdfRenderer);
    $report = new class extends TestReport
    {
        public $shouldValidate = true;

        public function query(Request $request)
        {
            // Return 1500 items (default is 1000, but config is 2000)
            return collect(range(1, 1500));
        }
    };
    $request = Request::create('/report', 'GET');

    // Should not throw
    $pdfRenderer->shouldReceive('download');
    $manager->process($report, $request);

    expect(true)->toBeTrue();
});

it('validates limits and passes title in download and stream', function (string $method) use (&$pdfRenderer) {
    $manager = new LaravelReports($pdfRenderer);
    $report = new class extends TestReport
    {
        public $shouldValidate = true;

        public function query(Request $request)
        {
            return collect([1, 2]);
        }
    };
    $request = Request::create('/report', 'GET');

    $pdfRenderer->shouldReceive($method)
        ->with(
            'test-view',
            Mockery::on(fn (array $data) => ($data['title'] ?? null) === 'Custom Title'),
            Mockery::any(),
            Mockery::any(),
            'test.pdf'
        )
        ->once()
        ->andReturn(new Response($method));

    $response = $manager->{$method}($report, $request, 'Custom Title');
    expect($response->getContent())->toBe($method);
})->with(['download', 'stream']);

it('throws exception in download and stream when validation fails', function (string $method, array $data, string $message) use (&$pdfRenderer) {
    $manager = new LaravelReports($pdfRenderer);
    $report = new class($data) extends TestReport
    {
        public $shouldValidate = true;

        public function __construct(public array $dataset) {}

        public function query(Request $request)
        {
            return collect($this->dataset);
        }
    };

    $request = Request::create('/report', 'GET');

    expect(fn () => $manager->{$method}($report, $request))
        ->toThrow(ReportException::class, $message);
})->with([
    'download empty' => ['download', [], 'No data available'],
    'stream empty' => ['stream', [], 'No data available'],
    'download exceeds limit' => ['download', range(1, 1001), 'exceeds the allowed limit'],
    'stream exceeds limit' => ['stream', range(1, 1001), 'exceeds the allowed limit'],
]);

it('downloads when preview or stream query parameter is falsy', function (array $query) use (&$pdfRenderer) {
    $manager = new LaravelReports($pdfRenderer);
    $report = new TestReport;
    $request = Request::create('/report', 'GET', $query);

    $pdfRenderer->shouldReceive('download')
        ->with('test-view', Mockery::any(), Mockery::any(), Mockery::any(), 'test.pdf')
        ->once()
        ->andReturn(new Response('downloaded'));

    $pdfRenderer->shouldNotReceive('stream');

    $response = $manager->process($report, $request);
    expect($response->getContent())->toBe('downloaded');
})->with([
    'preview=0' => [['preview' => '0']],
    'preview=false' => [['preview' => 'false']],
    'stream=0' => [['stream' => '0']],
]);

it('sanitizes report filename and falls back when empty', function (string $raw, string $expected) use (&$pdfRenderer) {
    $manager = new LaravelReports($pdfRenderer);
    $report = new class($raw) extends TestReport
    {
        public function __construct(private string $rawFilename) {}

        public function filename(): string
        {
            return $this->rawFilename;
        }
    };

    $pdfRenderer->shouldReceive('download')
        ->with('test-view', Mockery::any(), Mockery::any(), Mockery::any(), $expected)
        ->once()
        ->andReturn(new Response('downloaded'));

    $manager->process($report, Request::create('/report', 'GET'));
})->with([
    'path separators and quotes' => ["../dir\\sales\"report\r\n.pdf", '..dirsalesreport.pdf'],
    'empty after sanitization' => ["\r\n\"/\\", 'report.pdf'],
]);

it('disables upper limit when configured limit is zero or null while still rejecting empty datasets', function (?int $limit) use (&$pdfRenderer) {
    config(['reports.limit' => $limit]);

    $manager = new LaravelReports($pdfRenderer);
    $largeReport = new class extends TestReport
    {
        public $shouldValidate = true;

        public function query(Request $request)
        {
            return collect(range(1, 1500));
        }
    };

    $pdfRenderer->shouldReceive('download')->once()->andReturn(new Response('downloaded'));
    $manager->process($largeReport, Request::create('/report', 'GET'));

    $emptyReport = new class extends TestReport
    {
        public $shouldValidate = true;

        public function query(Request $request)
        {
            return collect([]);
        }
    };

    expect(fn () => $manager->process($emptyReport, Request::create('/report', 'GET')))
        ->toThrow(ReportException::class, 'No data available');
})->with([
    'zero limit' => [0],
    'null limit' => [null],
]);

it('throws EmptyReportException and ReportLimitExceededException as ReportException subclasses', function (string $method, array $data, string $expectedException, string $message) {
    $rawRenderer = Mockery::mock(RawPdfRenderer::class);
    $manager = new LaravelReports($rawRenderer);

    $report = new class($data) extends TestReport
    {
        public $shouldValidate = true;

        public function __construct(public array $dataset) {}

        public function query(Request $request)
        {
            return collect($this->dataset);
        }
    };

    $call = fn () => $method === 'output'
        ? $manager->output($report, Request::create('/report', 'GET'))
        : $manager->{$method}($report, Request::create('/report', 'GET'));

    expect($call)
        ->toThrow($expectedException, $message)
        ->and(is_subclass_of($expectedException, ReportException::class))->toBeTrue();
})->with([
    'process empty' => ['process', [], EmptyReportException::class, 'No data available'],
    'download empty' => ['download', [], EmptyReportException::class, 'No data available'],
    'stream empty' => ['stream', [], EmptyReportException::class, 'No data available'],
    'output empty' => ['output', [], EmptyReportException::class, 'No data available'],
    'process exceeds limit' => ['process', range(1, 1001), ReportLimitExceededException::class, 'exceeds the allowed limit'],
    'download exceeds limit' => ['download', range(1, 1001), ReportLimitExceededException::class, 'exceeds the allowed limit'],
    'stream exceeds limit' => ['stream', range(1, 1001), ReportLimitExceededException::class, 'exceeds the allowed limit'],
    'output exceeds limit' => ['output', range(1, 1001), ReportLimitExceededException::class, 'exceeds the allowed limit'],
]);

it('returns raw PDF bytes from output with an explicit request and title', function () {
    $rawRenderer = Mockery::mock(RawPdfRenderer::class);
    $manager = new LaravelReports($rawRenderer);
    $report = new TestReportWithExtras;
    $request = Request::create('/report?status=paid', 'GET');

    $rawRenderer->shouldReceive('output')
        ->with(
            'test-view',
            Mockery::on(function (array $data) {
                return ($data['title'] ?? null) === 'Sales Summary'
                    && ($data['filters']['status'] ?? null) === 'paid'
                    && ($data['extra'] ?? null) === 'value'
                    && ($data['summary']['total'] ?? null) === 2;
            }),
            'a4',
            'landscape'
        )
        ->once()
        ->andReturn('%PDF-raw-bytes');

    $bytes = $manager->output($report, $request, 'Sales Summary');

    expect($bytes)->toBe('%PDF-raw-bytes');
});

it('returns raw PDF bytes from output without passing a request', function () {
    $rawRenderer = Mockery::mock(RawPdfRenderer::class);
    $manager = new LaravelReports($rawRenderer);
    $report = new TestReport;

    $rawRenderer->shouldReceive('output')
        ->with(
            'test-view',
            Mockery::on(function (array $data) {
                return ($data['title'] ?? null) === 'Report'
                    && ($data['filters'] ?? null) === []
                    && count($data['data']) === 2;
            }),
            'letter',
            'portrait'
        )
        ->once()
        ->andReturn('%PDF-no-request');

    expect($manager->output($report))->toBe('%PDF-no-request');
});

it('throws ReportException fast when output is called with a renderer that does not implement RawPdfRenderer', function () {
    $basicRenderer = Mockery::mock(PdfRenderer::class);
    $manager = new LaravelReports($basicRenderer);

    $calls = 0;
    $report = new class($calls) extends TestReport
    {
        public function __construct(private int &$calls) {}

        public function query(Request $request)
        {
            $this->calls++;

            return collect(['item']);
        }
    };

    expect(fn () => $manager->output($report))
        ->toThrow(ReportException::class, RawPdfRenderer::class)
        ->and($calls)->toBe(0);
});
