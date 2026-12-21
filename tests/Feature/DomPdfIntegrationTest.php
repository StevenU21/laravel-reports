<?php

use Deifhelt\LaravelReports\Interfaces\ReportDefinition;
use Deifhelt\LaravelReports\LaravelReports;
use Deifhelt\LaravelReports\Traits\DefaultReportConfiguration;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;

afterEach(function () {
    File::deleteDirectory(app_path('Reports'));
    File::deleteDirectory(resource_path('views/reports'));
    File::deleteDirectory(base_path('tests/Feature/Reports'));
});

it('renders a real PDF via DomPdfRenderer for download and stream using generated view', function () {
    $this->artisan('make:report', ['name' => 'IntegrationSampleReport'])
        ->assertExitCode(0);

    $manager = app(LaravelReports::class);

    $report = new class implements ReportDefinition
    {
        use DefaultReportConfiguration;

        public function query(Request $request)
        {
            return collect([
                (object) ['id' => 1, 'description' => 'Sample item', 'created_at' => '2026-01-01 10:00:00'],
            ]);
        }

        public function view(): string
        {
            return 'reports.integration-sample-report';
        }

        public function filename(): string
        {
            return 'integration-sample.pdf';
        }
    };

    $downloadResponse = $manager->process($report, Request::create('/reports/integration', 'GET'), 'Integration Sample');

    expect($downloadResponse->getStatusCode())->toBe(200)
        ->and($downloadResponse->headers->get('content-type'))->toContain('application/pdf')
        ->and($downloadResponse->headers->get('content-disposition'))->toContain('attachment')
        ->and($downloadResponse->headers->get('content-disposition'))->toContain('integration-sample.pdf')
        ->and($downloadResponse->getContent())->toStartWith('%PDF-');

    $streamResponse = $manager->process($report, Request::create('/reports/integration', 'GET', ['preview' => 1]), 'Integration Sample');

    expect($streamResponse->getStatusCode())->toBe(200)
        ->and($streamResponse->headers->get('content-type'))->toContain('application/pdf')
        ->and($streamResponse->headers->get('content-disposition'))->toContain('inline')
        ->and($streamResponse->headers->get('content-disposition'))->toContain('integration-sample.pdf')
        ->and($streamResponse->getContent())->toStartWith('%PDF-');

    $rawOutput = $manager->output($report);

    expect($rawOutput)->toBeString()
        ->and($rawOutput)->toStartWith('%PDF-');
});
