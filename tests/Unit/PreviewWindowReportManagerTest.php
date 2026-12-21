<?php

use Deifhelt\LaravelReports\Interfaces\PreviewWindowOpener;
use Deifhelt\LaravelReports\Interfaces\ReportDefinition;
use Deifhelt\LaravelReports\LaravelReports;
use Deifhelt\LaravelReports\Preview\PreviewWindowReportManager;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Mockery\MockInterface;
use Symfony\Component\HttpFoundation\Response;

it('opens a preview window after validating limit', function () {
    /** @var LaravelReports|MockInterface $reports */
    $reports = Mockery::mock(LaravelReports::class);
    /** @var PreviewWindowOpener|MockInterface $opener */
    $opener = Mockery::mock(PreviewWindowOpener::class);

    $report = new class implements ReportDefinition
    {
        public function query(Request $request)
        {
            return collect([1, 2, 3]);
        }

        public function view(): string
        {
            return 'x';
        }

        public function filename(): string
        {
            return 'x.pdf';
        }

        public function shouldValidateLimit(): bool
        {
            return true;
        }
    };

    $request = Request::create('/exports/sales', 'GET', ['status' => 'paid']);

    $reports->shouldReceive('validateQuery')->once();
    $opener->shouldReceive('openPdfWindow')
        ->with(
            'exports.sales.stream',
            Mockery::on(function (array $params) {
                return ($params['status'] ?? null) === 'paid'
                    && ($params['preview'] ?? null) === 1;
            }),
            'Reporte'
        )
        ->once();

    $manager = new PreviewWindowReportManager($reports, $opener);

    $response = $manager->process(
        report: $report,
        request: $request,
        title: 'Reporte',
        route: 'exports.sales.stream',
    );

    expect($response)->toBeInstanceOf(Response::class)
        ->and($response->getStatusCode())->toBe(204);
});

it('returns the PDF response when preview is requested', function () {
    /** @var LaravelReports|MockInterface $reports */
    $reports = Mockery::mock(LaravelReports::class);
    /** @var PreviewWindowOpener|MockInterface $opener */
    $opener = Mockery::mock(PreviewWindowOpener::class);

    $report = new class implements ReportDefinition
    {
        public function query(Request $request)
        {
            return collect([1]);
        }

        public function view(): string
        {
            return 'x';
        }

        public function filename(): string
        {
            return 'x.pdf';
        }

        public function shouldValidateLimit(): bool
        {
            return true;
        }
    };

    $request = Request::create('/exports/sales', 'GET', ['preview' => 1]);

    $pdfResponse = new Response('pdf');

    $reports->shouldReceive('process')
        ->with($report, $request, 'Reporte')
        ->once()
        ->andReturn($pdfResponse);

    $reports->shouldNotReceive('validateQuery');
    $opener->shouldNotReceive('openPdfWindow');

    $manager = new PreviewWindowReportManager($reports, $opener);

    $response = $manager->process(
        report: $report,
        request: $request,
        title: 'Reporte',
        route: 'exports.sales.stream',
    );

    expect($response)->toBe($pdfResponse);
});

it('does not let query string parameters overwrite route parameters', function () {
    /** @var LaravelReports|MockInterface $reports */
    $reports = Mockery::mock(LaravelReports::class);
    /** @var PreviewWindowOpener|MockInterface $opener */
    $opener = Mockery::mock(PreviewWindowOpener::class);

    $report = new class implements ReportDefinition
    {
        public function query(Request $request)
        {
            return collect([1]);
        }

        public function view(): string
        {
            return 'x';
        }

        public function filename(): string
        {
            return 'x.pdf';
        }

        public function shouldValidateLimit(): bool
        {
            return false;
        }
    };

    $boundSale = new class
    {
        public function getRouteKey(): int
        {
            return 10;
        }
    };

    $route = new Route(['GET'], '/exports/sales/{sale}/preview', fn () => null);
    $request = Request::create('/exports/sales/10/preview?sale=999&status=paid', 'GET');
    $route->bind($request);
    $route->setParameter('sale', $boundSale);
    $request->setRouteResolver(fn () => $route);

    $opener->shouldReceive('openPdfWindow')
        ->with(
            'exports.sales.stream',
            Mockery::on(function (array $params) {
                return ($params['sale'] ?? null) === 10
                    && ($params['status'] ?? null) === 'paid'
                    && ($params['preview'] ?? null) === 1;
            }),
            'Reporte'
        )
        ->once();

    $manager = new PreviewWindowReportManager($reports, $opener);

    $response = $manager->process(
        report: $report,
        request: $request,
        title: 'Reporte',
        route: 'exports.sales.stream',
    );

    expect($response->getStatusCode())->toBe(204);
});

it('treats falsy preview and stream flags as window-open requests', function (array $query) {
    /** @var LaravelReports|MockInterface $reports */
    $reports = Mockery::mock(LaravelReports::class);
    /** @var PreviewWindowOpener|MockInterface $opener */
    $opener = Mockery::mock(PreviewWindowOpener::class);

    $report = new class implements ReportDefinition
    {
        public function query(Request $request)
        {
            return collect([1]);
        }

        public function view(): string
        {
            return 'x';
        }

        public function filename(): string
        {
            return 'x.pdf';
        }

        public function shouldValidateLimit(): bool
        {
            return false;
        }
    };

    $request = Request::create('/exports/sales', 'GET', $query);

    $reports->shouldNotReceive('process');
    $opener->shouldReceive('openPdfWindow')
        ->with('exports.sales.stream', Mockery::on(fn (array $params) => ($params['preview'] ?? null) === 1), 'Reporte')
        ->once();

    $manager = new PreviewWindowReportManager($reports, $opener);

    $response = $manager->process(
        report: $report,
        request: $request,
        title: 'Reporte',
        route: 'exports.sales.stream',
    );

    expect($response->getStatusCode())->toBe(204);
})->with([
    'preview=0' => [['preview' => '0']],
    'stream=false' => [['stream' => 'false']],
]);

it('gives extraParams priority over route and query params while forcing preview=1', function () {
    /** @var LaravelReports|MockInterface $reports */
    $reports = Mockery::mock(LaravelReports::class);
    /** @var PreviewWindowOpener|MockInterface $opener */
    $opener = Mockery::mock(PreviewWindowOpener::class);

    $report = new class implements ReportDefinition
    {
        public function query(Request $request)
        {
            return collect([1]);
        }

        public function view(): string
        {
            return 'x';
        }

        public function filename(): string
        {
            return 'x.pdf';
        }

        public function shouldValidateLimit(): bool
        {
            return false;
        }
    };

    $route = new Route(['GET'], '/exports/sales/{sale}/preview', fn () => null);
    $request = Request::create('/exports/sales/10/preview?mode=brief&preview=0', 'GET');
    $route->bind($request);
    $route->setParameter('sale', '10');
    $request->setRouteResolver(fn () => $route);

    $opener->shouldReceive('openPdfWindow')
        ->with(
            'exports.sales.stream',
            Mockery::on(function (array $params) {
                return ($params['sale'] ?? null) === '20'
                    && ($params['mode'] ?? null) === 'full'
                    && ($params['preview'] ?? null) === 1;
            }),
            'Reporte'
        )
        ->once();

    $manager = new PreviewWindowReportManager($reports, $opener);

    $response = $manager->process(
        report: $report,
        request: $request,
        title: 'Reporte',
        route: 'exports.sales.stream',
        extraParams: ['sale' => '20', 'mode' => 'full', 'preview' => 0],
    );

    expect($response->getStatusCode())->toBe(204);
});
