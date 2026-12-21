<?php

use Deifhelt\LaravelReports\Exceptions\ReportException;
use Deifhelt\LaravelReports\Interfaces\PdfRenderer;
use Deifhelt\LaravelReports\Interfaces\ReportDefinition;
use Deifhelt\LaravelReports\LaravelReports;
use Deifhelt\LaravelReports\Traits\DefaultReportConfiguration;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;

class LrTenant extends Model
{
    protected $table = 'lr_tenants';

    public $timestamps = false;

    protected $guarded = [];
}

class LrPurchase extends Model
{
    protected $table = 'lr_purchases';

    public $timestamps = false;

    protected $guarded = [];

    public function tenant()
    {
        return $this->belongsTo(LrTenant::class, 'tenant_id');
    }
}

$pdfRenderer = null;

beforeEach(function () use (&$pdfRenderer) {
    Schema::dropAllTables();

    Schema::create('lr_tenants', function (Blueprint $table) {
        $table->increments('id');
        $table->string('name');
    });

    Schema::create('lr_purchases', function (Blueprint $table) {
        $table->increments('id');
        $table->unsignedInteger('tenant_id');
        $table->string('status');
    });

    $tenantA = LrTenant::query()->create(['name' => 'A']);
    $tenantB = LrTenant::query()->create(['name' => 'B']);

    LrPurchase::query()->create(['tenant_id' => $tenantA->id, 'status' => 'paid']);
    LrPurchase::query()->create(['tenant_id' => $tenantA->id, 'status' => 'pending']);
    LrPurchase::query()->create(['tenant_id' => $tenantB->id, 'status' => 'paid']);

    $pdfRenderer = Mockery::mock(PdfRenderer::class);
    $pdfRenderer->shouldReceive('stream')->andReturn(new Response('streamed'))->byDefault();
    $pdfRenderer->shouldReceive('download')->andReturn(new Response('downloaded'))->byDefault();
});

it('evaluates query only once during process', function () use (&$pdfRenderer) {
    $manager = new LaravelReports($pdfRenderer);

    $calls = 0;
    $report = new class($calls) implements ReportDefinition
    {
        use DefaultReportConfiguration;

        public function __construct(private int &$calls) {}

        public function query(Request $request)
        {
            $this->calls++;

            return collect([1, 2]);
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
            return true;
        }
    };

    $pdfRenderer->shouldReceive('download')
        ->with('test-view', Mockery::any(), Mockery::any(), Mockery::any(), 'test.pdf')
        ->once()
        ->andReturn(new Response('downloaded'));

    $manager->process($report, Request::create('/report', 'GET'));

    expect($calls)->toBe(1);
});

it('supports eloquent builder with when filters', function () use (&$pdfRenderer) {
    $manager = new LaravelReports($pdfRenderer);

    $report = new class implements ReportDefinition
    {
        use DefaultReportConfiguration;

        public function query(Request $request)
        {
            return LrPurchase::query()
                ->when($request->has('status'), fn ($q) => $q->where('status', $request->get('status')));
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
            return true;
        }
    };

    $pdfRenderer->shouldReceive('download')
        ->with(
            'test-view',
            Mockery::on(function (array $data) {
                return $data['data'] instanceof Collection
                    && $data['data']->count() === 2
                    && ($data['filters']['status'] ?? null) === 'paid';
            }),
            Mockery::any(),
            Mockery::any(),
            'test.pdf'
        )
        ->once()
        ->andReturn(new Response('downloaded'));

    $response = $manager->process($report, Request::create('/report', 'GET', ['status' => 'paid']));
    expect($response->getContent())->toBe('downloaded');
});

it('supports relation queries', function () use (&$pdfRenderer) {
    $manager = new LaravelReports($pdfRenderer);

    $tenantA = LrTenant::query()->where('name', 'A')->firstOrFail();

    $report = new class($tenantA) implements ReportDefinition
    {
        use DefaultReportConfiguration;

        public function __construct(private LrTenant $tenant) {}

        public function query(Request $request)
        {
            return $this->tenant->hasMany(LrPurchase::class, 'tenant_id');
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
            return true;
        }
    };

    $pdfRenderer->shouldReceive('download')
        ->with(
            'test-view',
            Mockery::on(function (array $data) {
                return $data['data'] instanceof Collection && $data['data']->count() === 2;
            }),
            Mockery::any(),
            Mockery::any(),
            'test.pdf'
        )
        ->once()
        ->andReturn(new Response('downloaded'));

    $manager->process($report, Request::create('/report', 'GET'));
});

it('only exposes query-string parameters as filters to the view', function () use (&$pdfRenderer) {
    $manager = new LaravelReports($pdfRenderer);

    $report = new class implements ReportDefinition
    {
        use DefaultReportConfiguration;

        public function query(Request $request)
        {
            return collect([1]);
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
            return false;
        }
    };

    $pdfRenderer->shouldReceive('download')
        ->with(
            'test-view',
            Mockery::on(function (array $data) {
                return ($data['filters']['status'] ?? null) === 'paid'
                    && ! array_key_exists('secret', $data['filters']);
            }),
            Mockery::any(),
            Mockery::any(),
            'test.pdf'
        )
        ->once();

    // 'secret' is in body (POST), not in query-string
    $request = Request::create('/report?status=paid', 'POST', ['secret' => 'do-not-leak']);
    $manager->process($report, $request);
});

it('normalizes plain array queries without double-wrapping', function () use (&$pdfRenderer) {
    $manager = new LaravelReports($pdfRenderer);

    $report = new class implements ReportDefinition
    {
        use DefaultReportConfiguration;

        public function query(Request $request)
        {
            return ['a', 'b', 'c'];
        }

        public function summary(Collection $data): array
        {
            return ['count' => $data->count(), 'first' => $data->first()];
        }

        public function viewData(Collection $data): array
        {
            return ['data' => $data, 'normalized_count' => $data->count()];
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
            return true;
        }
    };

    $pdfRenderer->shouldReceive('download')
        ->with(
            'test-view',
            Mockery::on(function (array $data) {
                return $data['normalized_count'] === 3
                    && $data['summary']['count'] === 3
                    && $data['summary']['first'] === 'a'
                    && $data['data']->count() === 3;
            }),
            Mockery::any(),
            Mockery::any(),
            'test.pdf'
        )
        ->once();

    $manager->process($report, Request::create('/report', 'GET'));
});

it('normalizes null queries to an empty collection and rejects them when validating limit', function () use (&$pdfRenderer) {
    $manager = new LaravelReports($pdfRenderer);

    $unvalidatedReport = new class implements ReportDefinition
    {
        use DefaultReportConfiguration;

        public function query(Request $request)
        {
            return null;
        }

        public function summary(Collection $data): array
        {
            return ['count' => $data->count()];
        }

        public function viewData(Collection $data): array
        {
            return ['data' => $data, 'empty' => $data->isEmpty()];
        }

        public function view(): string
        {
            return 'test-view';
        }

        public function filename(): string
        {
            return 'test.pdf';
        }
    };

    $pdfRenderer->shouldReceive('download')
        ->with(
            'test-view',
            Mockery::on(fn (array $data) => $data['empty'] === true && $data['summary']['count'] === 0),
            Mockery::any(),
            Mockery::any(),
            'test.pdf'
        )
        ->once();

    $manager->process($unvalidatedReport, Request::create('/report', 'GET'));

    $validatedReport = new class implements ReportDefinition
    {
        use DefaultReportConfiguration;

        public function query(Request $request)
        {
            return null;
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
            return true;
        }
    };

    expect(fn () => $manager->process($validatedReport, Request::create('/report', 'GET')))
        ->toThrow(ReportException::class, 'No data available');
});

it('supports a single eloquent model as query result when validating limit', function () use (&$pdfRenderer) {
    $manager = new LaravelReports($pdfRenderer);
    $tenantA = LrTenant::query()->where('name', 'A')->firstOrFail();

    $report = new class($tenantA) implements ReportDefinition
    {
        use DefaultReportConfiguration;

        public function __construct(private LrTenant $tenant) {}

        public function query(Request $request)
        {
            return $this->tenant;
        }

        public function summary(Collection $data): array
        {
            return ['count' => $data->count()];
        }

        public function viewData(Collection $data): array
        {
            return ['data' => $data, 'first_name' => $data->first()?->name];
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
            return true;
        }
    };

    $pdfRenderer->shouldReceive('download')
        ->with(
            'test-view',
            Mockery::on(function (array $data) {
                return $data['summary']['count'] === 1
                    && $data['first_name'] === 'A';
            }),
            Mockery::any(),
            Mockery::any(),
            'test.pdf'
        )
        ->once();

    $manager->process($report, Request::create('/report', 'GET'));
});

it('respects builder limit without mutating the original builder during validation', function () use (&$pdfRenderer) {
    config(['reports.limit' => 2]);

    $manager = new LaravelReports($pdfRenderer);

    $report = new class implements ReportDefinition
    {
        use DefaultReportConfiguration;

        public function query(Request $request)
        {
            return LrPurchase::query()->limit(1);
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
            return true;
        }
    };

    $pdfRenderer->shouldReceive('download')
        ->with(
            'test-view',
            Mockery::on(fn (array $data) => $data['data'] instanceof Collection && $data['data']->count() === 1),
            Mockery::any(),
            Mockery::any(),
            'test.pdf'
        )
        ->once();

    $manager->process($report, Request::create('/report', 'GET'));
});
