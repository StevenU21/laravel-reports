<?php

use Illuminate\Support\Facades\File;

afterEach(function () {
    File::deleteDirectory(app_path('Reports'));
    File::deleteDirectory(resource_path('views/reports'));
    File::deleteDirectory(base_path('tests/Feature/Reports'));
});

it('can create a basic report command with view and test', function () {
    $this->artisan('make:report', ['name' => 'UserReport'])
        ->assertExitCode(0);

    // Verify Report Class
    $path = app_path('Reports/UserReport.php');
    expect(File::exists($path))->toBeTrue();

    $content = File::get($path);
    expect($content)
        ->toContain('namespace App\Reports;')
        ->toContain('class UserReport implements ReportDefinition')
        ->toContain("return 'reports.user-report';")
        ->toContain("return 'user_report_'")
        ->not->toContain('use App\Models');

    // Verify View
    $viewPath = resource_path('views/reports/user-report.blade.php');
    expect(File::exists($viewPath))->toBeTrue();
    expect(File::get($viewPath))
        ->toContain('<h1>UserReport</h1>')
        ->toContain('@forelse($data as $item)');

    // Verify Test
    $testPath = base_path('tests/Feature/Reports/UserReportTest.php');
    expect(File::exists($testPath))->toBeTrue();
    expect(File::get($testPath))->toContain("use App\Reports\UserReport;");
});

it('can create a report with model option', function () {
    $this->artisan('make:report', ['name' => 'ProductReport', '--model' => 'Product'])
        ->assertExitCode(0);

    $path = app_path('Reports/ProductReport.php');
    expect(File::exists($path))->toBeTrue();

    $content = File::get($path);
    expect($content)
        ->toContain('namespace App\Reports;')
        ->toContain('use App\Models\Product;')
        ->toContain('return Product::query();');
});

it('can create a report in subdirectory', function () {
    $this->artisan('make:report', ['name' => 'Sales\\DailyReport'])
        ->assertExitCode(0);

    $path = app_path('Reports/Sales/DailyReport.php');
    expect(File::exists($path))->toBeTrue();

    $content = File::get($path);
    expect($content)
        ->toContain('namespace App\Reports\Sales;')
        ->toContain('class DailyReport')
        ->toContain("return 'reports.sales.daily-report';");

    // Verify view in subdirectory
    $viewPath = resource_path('views/reports/sales/daily-report.blade.php');
    expect(File::exists($viewPath))->toBeTrue();
    expect(File::get($viewPath))->toContain('@forelse($data as $item)');

    // Verify test in subdirectory
    $testPath = base_path('tests/Feature/Reports/Sales/DailyReportTest.php');
    expect(File::exists($testPath))->toBeTrue();
    expect(File::get($testPath))
        ->toContain('use App\Reports\Sales\DailyReport;')
        ->toContain("expect(\$report->view())->toBe('reports.sales.daily-report');");
});

it('can create a report in subdirectory using forward slashes', function () {
    $this->artisan('make:report', ['name' => 'Finance/MonthlyReport'])
        ->assertExitCode(0);

    $path = app_path('Reports/Finance/MonthlyReport.php');
    expect(File::exists($path))->toBeTrue();
    expect(File::get($path))
        ->toContain('namespace App\Reports\Finance;')
        ->toContain('class MonthlyReport')
        ->toContain("return 'reports.finance.monthly-report';");

    $viewPath = resource_path('views/reports/finance/monthly-report.blade.php');
    expect(File::exists($viewPath))->toBeTrue();
    expect(File::get($viewPath))->toContain('@forelse($data as $item)');

    $testPath = base_path('tests/Feature/Reports/Finance/MonthlyReportTest.php');
    expect(File::exists($testPath))->toBeTrue();
    expect(File::get($testPath))
        ->toContain('use App\Reports\Finance\MonthlyReport;')
        ->toContain("expect(\$report->view())->toBe('reports.finance.monthly-report');");
});
