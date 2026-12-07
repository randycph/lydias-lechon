<?php

namespace Tests\Feature;

use App\EcommerceModel\JobOrder;
use App\EcommerceModel\SalesPayment;
use App\Http\Controllers\EcommerceControllers\BranchController;
use App\Http\Controllers\EcommerceControllers\PaymayaController;
use App\Http\Controllers\Settings\AuditInteractionController;
use App\Http\Controllers\Settings\AuditReportActionController;
use App\Http\Controllers\Settings\CustomerController;
use App\Http\Middleware\AuditRequest;
use App\Listeners\LinkAuditSession;
use App\Models\AuditEvent;
use App\Models\Rolepermission;
use App\Models\User;
use App\Services\AuditTrail;
use Illuminate\Auth\Events\Login;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Foundation\Testing\TestCase;
use Tests\CreatesApplication;

class AuditTrailTest extends TestCase
{
    use CreatesApplication;

    protected function setUp(): void
    {
        $configuredDatabase = getenv('DB_DATABASE');
        if (!$configuredDatabase || ($configuredDatabase !== ':memory:' && !str_starts_with($configuredDatabase, 'audit_check_'))) {
            $this->markTestSkipped('Audit tests require an explicit isolated audit_check_ database or in-memory SQLite.');
        }

        parent::setUp();

        $database = \DB::connection()->getDatabaseName();
        if ($database !== ':memory:' && !str_starts_with($database, 'audit_check_')) {
            $this->markTestSkipped('The active connection is not an isolated audit database.');
        }

        Schema::dropIfExists('ecommerce_sales_payments');
        Schema::dropIfExists('ecommerce_sales_headers');
        Schema::dropIfExists('audit_events');
        Schema::dropIfExists('audit_test_items');
        $migration = require database_path('migrations/2026_12_07_000000_create_audit_events_table.php');
        $migration->up();
        Schema::create('audit_test_items', function ($table) {
            $table->increments('id');
            $table->string('name');
            $table->string('password')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function test_customer_bulk_deactivation_changes_each_customer_and_records_actor(): void
    {
        Schema::create('users', function ($table) {
            $table->increments('id');
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('user_type')->nullable();
            $table->integer('role_id')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('user_id')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });
        \DB::table('users')->insert([
            ['id' => 1, 'name' => 'Admin', 'user_type' => 'cms', 'role_id' => 1, 'is_active' => 1],
            ['id' => 2, 'name' => 'First Customer', 'user_type' => 'customer', 'role_id' => 6, 'is_active' => 1],
            ['id' => 3, 'name' => 'Second Customer', 'user_type' => 'customer', 'role_id' => 6, 'is_active' => 1],
        ]);
        Auth::setUser(User::findOrFail(1));
        $controller = (new \ReflectionClass(CustomerController::class))->newInstanceWithoutConstructor();
        $request = Request::create('/customers/deactivate/bulk', 'POST', [
            'users' => '2|3',
            'status' => 0,
        ]);

        $controller->bulkDeactivate($request);

        $this->assertSame(0, (int) User::findOrFail(2)->is_active);
        $this->assertSame(0, (int) User::findOrFail(3)->is_active);
        $events = AuditEvent::where('event_type', 'model_updated')->orderBy('id')->get();
        $this->assertCount(2, $events);
        $this->assertSame(1, (int) $events[0]->actor_id);
        $this->assertStringContainsString('deactivated customer First Customer', $events[0]->description);
        $this->assertSame(1, (int) json_decode($events[0]->old_values, true)['is_active']);
        $this->assertSame(0, (int) json_decode($events[0]->new_values, true)['is_active']);

        User::findOrFail(2)->update(['role_id' => 7]);
        $roleEvent = AuditEvent::where('event_type', 'model_updated')->orderByDesc('id')->firstOrFail();
        $this->assertStringContainsString('changed the role for customer First Customer', $roleEvent->description);
        $this->assertSame(6, (int) json_decode($roleEvent->old_values, true)['role_id']);
        $this->assertSame(7, (int) json_decode($roleEvent->new_values, true)['role_id']);
    }

    public function test_model_and_bulk_changes_record_before_after_and_redact_secrets(): void
    {
        $item = AuditTestItem::create(['name' => 'before', 'password' => 'private']);
        $item->update(['name' => 'middle']);
        app(AuditTrail::class)->updateWhere(AuditTestItem::whereKey($item->id), ['name' => 'after']);
        app(AuditTrail::class)->deleteWhere(AuditTestItem::whereKey($item->id));

        $events = AuditEvent::orderBy('id')->get();
        $this->assertCount(4, $events);
        $this->assertStringNotContainsString('private', $events[0]->new_values);
        $this->assertStringContainsString('[REDACTED]', $events[0]->new_values);
        $this->assertSame('before', json_decode($events[1]->old_values, true)['name']);
        $this->assertSame('middle', json_decode($events[2]->old_values, true)['name']);
        $this->assertSame('after', json_decode($events[2]->new_values, true)['name']);
        $this->assertSame('after', json_decode($events[3]->old_values, true)['name']);
    }

    public function test_bulk_restore_and_relationship_changes_are_recorded(): void
    {
        Schema::create('audit_test_tags', function ($table) {
            $table->increments('id');
        });
        Schema::create('audit_test_item_tag', function ($table) {
            $table->unsignedInteger('item_id');
            $table->unsignedInteger('tag_id');
        });
        \DB::table('audit_test_tags')->insert([['id' => 1], ['id' => 2]]);
        $item = AuditTestItem::create(['name' => 'item']);
        $audit = app(AuditTrail::class);
        $audit->changeRelation($item->tags(), 'sync', [1, 2]);
        $audit->changeRelation($item->tags(), 'detach', [1]);
        $audit->deleteWhere(AuditTestItem::whereKey($item->id));
        $audit->restoreWhere(AuditTestItem::whereKey($item->id));

        $relations = AuditEvent::where('event_type', 'relation_updated')->orderBy('id')->get();
        $this->assertCount(2, $relations);
        $this->assertSame(['1', '2'], json_decode($relations[0]->new_values, true)['related_ids']);
        $this->assertSame(['2'], json_decode($relations[1]->new_values, true)['related_ids']);
        $this->assertNotNull(AuditEvent::where('event_type', 'model_restored')->first());
        $this->assertNotNull(AuditTestItem::find($item->id));
    }

    public function test_job_order_event_identifies_the_job_and_transaction(): void
    {
        Schema::create('job_orders', function ($table) {
            $table->increments('id');
            $table->string('jo_number');
            $table->string('sales_number');
            $table->softDeletes();
            $table->timestamps();
        });

        JobOrder::create([
            'jo_number' => 'JO123',
            'sales_number' => '0048849',
        ]);

        $event = AuditEvent::where('event_type', 'model_created')->firstOrFail();
        $this->assertSame('0048849', $event->reference);
        $this->assertSame('created job order #JO123 for transaction #0048849', $event->description);
    }

    public function test_branch_contact_replacement_records_before_and_after_numbers(): void
    {
        Schema::create('branches', function ($table) {
            $table->increments('id');
            foreach ([
                'name', 'code', 'address', 'contact_nos', 'contact_person', 'email_address',
                'hotline', 'branch_type', 'token', 'commissary', 'direction_link',
                'google_map_link', 'pickup_branch', 'delivery_branch', 'is_head_office',
                'jo_select_branch', 'status', 'user_id',
            ] as $column) {
                $table->string($column)->nullable();
            }
            $table->softDeletes();
            $table->timestamps();
        });
        Schema::create('branch_numbers', function ($table) {
            $table->increments('id');
            $table->unsignedInteger('branch_id');
            $table->string('type');
            $table->string('number');
            $table->string('name');
            $table->timestamps();
        });
        \DB::table('branches')->insert(['id' => 1, 'name' => 'Main']);
        \DB::table('branch_numbers')->insert([
            'branch_id' => 1,
            'type' => 'Mobile',
            'number' => '111',
            'name' => 'Office',
        ]);
        $admin = new User(['name' => 'Admin', 'email' => 'admin@example.com']);
        $admin->id = 99;
        Auth::setUser($admin);
        $controller = (new \ReflectionClass(BranchController::class))->newInstanceWithoutConstructor();
        $request = Request::create('/branch/1', 'PUT', [
            'name' => 'Main',
            'branches' => [['type' => 'Mobile', 'number' => '222', 'name' => 'Office']],
        ]);

        $controller->update($request, 1);

        $event = AuditEvent::where('event_type', 'branch_numbers_updated')->firstOrFail();
        $this->assertSame('111', json_decode($event->old_values, true)[0]['number']);
        $this->assertSame('222', json_decode($event->new_values, true)[0]['number']);
        $this->assertSame(99, (int) $event->actor_id);
        $this->assertSame('222', \DB::table('branch_numbers')->value('number'));
    }

    public function test_file_manager_rename_records_before_and_after_paths(): void
    {
        event(new \UniSharp\LaravelFilemanager\Events\FileWasRenamed('old/photo.jpg', 'new/photo.jpg'));

        $event = AuditEvent::where('event_type', 'file_manager')->firstOrFail();
        $this->assertSame('old/photo.jpg', json_decode($event->old_values, true)['path']);
        $this->assertSame('new/photo.jpg', json_decode($event->new_values, true)['path']);
        $this->assertStringContainsString('renamed file', $event->description);
    }

    public function test_bulk_force_delete_records_previous_values_and_removes_rows(): void
    {
        $item = AuditTestItem::create(['name' => 'previous leftover']);
        $deletedItem = AuditTestItem::create(['name' => 'previously deleted']);
        $deletedItem->delete();
        AuditEvent::where('event_type', 'model_deleted')->delete();

        $affected = app(AuditTrail::class)->forceDeleteWhere(
            AuditTestItem::whereIn('id', [$item->id, $deletedItem->id])
        );

        $events = AuditEvent::where('event_type', 'model_deleted')->orderBy('subject_id')->get();
        $this->assertSame(2, $affected);
        $this->assertNull(AuditTestItem::withTrashed()->find($item->id));
        $this->assertNull(AuditTestItem::withTrashed()->find($deletedItem->id));
        $this->assertCount(2, $events);
        $this->assertSame('previous leftover', json_decode($events[0]->old_values, true)['name']);
        $this->assertSame('previously deleted', json_decode($events[1]->old_values, true)['name']);
    }

    public function test_anonymous_payment_webhook_is_not_attributed_to_a_verified_gateway(): void
    {
        $session = new Store('audit_test', new ArraySessionHandler(120));
        $session->start();
        $request = Request::create('/paymaya-failure_wh', 'POST');
        $request->setLaravelSession($session);
        $route = new Route('POST', '/paymaya-failure_wh', []);
        $route->name('paymaya-failure_wh');
        $route->bind($request);
        $request->setRouteResolver(function () use ($route) {
            return $route;
        });
        $this->app->instance('request', $request);

        app(AuditTrail::class)->record('payment_signal', 'received payment callback');

        $event = AuditEvent::where('event_type', 'payment_signal')->firstOrFail();
        $this->assertSame('Payment callback (unverified)', $event->actor_name);
        $this->assertNull($event->actor_id);
    }

    public function test_maya_failure_webhook_records_signal_and_status_change(): void
    {
        Schema::create('ecommerce_sales_headers', function ($table) {
            $table->increments('id');
            $table->string('order_number');
            $table->softDeletes();
        });
        Schema::create('ecommerce_sales_payments', function ($table) {
            $table->increments('id');
            $table->unsignedInteger('sales_header_id');
            $table->string('payment_type');
            $table->string('status');
            $table->string('receipt_number');
            $table->softDeletes();
            $table->timestamps();
        });
        \DB::table('ecommerce_sales_headers')->insert(['id' => 1, 'order_number' => '0048849']);
        $payment = SalesPayment::create([
            'sales_header_id' => 1,
            'payment_type' => 'Paymaya',
            'status' => 'PENDING',
            'receipt_number' => 'checkout-123',
        ]);

        $response = (new PaymayaController())->failure_wh(Request::create('/paymaya-failure_wh', 'POST', [
            'id' => 'checkout-123',
        ]));

        $signal = AuditEvent::where('event_type', 'payment_signal')->firstOrFail();
        $change = AuditEvent::where('event_type', 'model_updated')->firstOrFail();
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('CANCELLED', $payment->fresh()->status);
        $this->assertSame('PENDING', json_decode($change->old_values, true)['status']);
        $this->assertSame('CANCELLED', json_decode($change->new_values, true)['status']);
        $this->assertStringContainsString('failure webhook', $signal->description);
        $this->assertSame('0048849', $signal->reference);
    }

    public function test_payment_status_uses_order_reference_and_redacts_card_number(): void
    {
        Schema::create('ecommerce_sales_headers', function ($table) {
            $table->increments('id');
            $table->string('order_number');
            $table->softDeletes();
        });
        Schema::create('ecommerce_sales_payments', function ($table) {
            $table->increments('id');
            $table->unsignedInteger('sales_header_id');
            $table->string('payment_type');
            $table->string('status');
            $table->string('cc_no')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });
        \DB::table('ecommerce_sales_headers')->insert(['id' => 1, 'order_number' => '0048849']);
        $payment = SalesPayment::create([
            'sales_header_id' => 1,
            'payment_type' => 'Maya',
            'status' => 'PENDING',
            'cc_no' => '123456789',
        ]);
        app(AuditTrail::class)->updateWhere(SalesPayment::whereKey($payment->id), ['status' => 'PAID']);

        $event = AuditEvent::where('event_type', 'model_updated')->firstOrFail();
        $this->assertSame('0048849', $event->reference);
        $this->assertStringContainsString('Maya payment for transaction #0048849', $event->description);
        $this->assertSame('PENDING', json_decode($event->old_values, true)['status']);
        $this->assertSame('PAID', json_decode($event->new_values, true)['status']);
        $this->assertStringNotContainsString('123456789', AuditEvent::first()->new_values);
    }

    public function test_raw_query_changes_and_transaction_rollback_are_audited(): void
    {
        $audit = app(AuditTrail::class);
        $query = \DB::table('audit_test_items');
        $audit->insertTable($query, ['name' => 'new', 'password' => 'secret']);
        $id = $query->value('id');
        $audit->updateTable(\DB::table('audit_test_items')->where('id', $id), ['name' => 'changed']);
        $audit->deleteTable(\DB::table('audit_test_items')->where('id', $id));

        $events = AuditEvent::orderBy('id')->get();
        $this->assertCount(3, $events);
        $this->assertStringNotContainsString('secret', $events[0]->new_values);
        $this->assertSame('new', json_decode($events[1]->old_values, true)['name']);
        $this->assertSame('changed', json_decode($events[1]->new_values, true)['name']);
        $this->assertSame('changed', json_decode($events[2]->old_values, true)['name']);

        \DB::beginTransaction();
        $audit->insertTable(\DB::table('audit_test_items'), ['name' => 'rolled back']);
        \DB::rollBack();
        $this->assertSame(3, AuditEvent::count());
        $this->assertFalse(\DB::table('audit_test_items')->where('name', 'rolled back')->exists());
    }

    public function test_admin_interaction_does_not_claim_success_or_log_sensitive_labels(): void
    {
        $admin = new User(['name' => 'Admin', 'email' => 'admin@example.com']);
        $admin->id = 99;
        Auth::setUser($admin);
        $request = Request::create('/admin/audit/interaction', 'POST', [
            'action' => 'click',
            'page' => 'sales-transaction.index',
            'label' => 'password=do-not-record',
        ]);

        $response = (new AuditInteractionController())->store($request);

        $event = AuditEvent::where('event_type', 'admin_interaction')->firstOrFail();
        $this->assertSame(204, $response->getStatusCode());
        $this->assertSame(99, (int) $event->actor_id);
        $this->assertSame('clicked sensitive control on sales-transaction.index', $event->description);
        $this->assertStringNotContainsString('do-not-record', $event->description);
    }

    public function test_role_permission_changes_have_meaningful_descriptions_and_values(): void
    {
        Schema::create('role_permission', function ($table) {
            $table->increments('id');
            $table->integer('role_id');
            $table->integer('permission_id');
            $table->integer('user_id');
            $table->boolean('isAllowed');
            $table->timestamps();
        });
        $permission = Rolepermission::create([
            'role_id' => 3,
            'permission_id' => 8,
            'user_id' => 1,
            'isAllowed' => 1,
        ]);
        $permission->update(['isAllowed' => 0]);

        $created = AuditEvent::where('event_type', 'model_created')->firstOrFail();
        $updated = AuditEvent::where('event_type', 'model_updated')->firstOrFail();
        $this->assertSame('granted permission #8 for role #3', $created->description);
        $this->assertSame('revoked permission #8 for role #3', $updated->description);
        $this->assertSame(1, (int) json_decode($updated->old_values, true)['isAllowed']);
        $this->assertSame(0, (int) json_decode($updated->new_values, true)['isAllowed']);
    }

    public function test_report_action_records_click_not_completed_export(): void
    {
        $admin = new User(['name' => 'Admin', 'email' => 'admin@example.com']);
        $admin->id = 99;
        Auth::setUser($admin);
        $request = Request::create('/admin/audit/report-action', 'POST', [
            'action' => 'excel',
            'report' => 'admin.report.sales',
        ]);

        $response = (new AuditReportActionController())->store($request);

        $event = AuditEvent::where('event_type', 'report_action_clicked')->firstOrFail();
        $this->assertSame(204, $response->getStatusCode());
        $this->assertSame(99, (int) $event->actor_id);
        $this->assertSame('admin.report.sales', $event->reference);
        $this->assertSame('clicked EXCEL on report admin.report.sales', $event->description);
    }

    public function test_report_action_rejects_unsupported_actions(): void
    {
        $request = Request::create('/admin/audit/report-action', 'POST', [
            'action' => 'execute',
            'report' => 'admin.report.sales',
        ]);

        try {
            (new AuditReportActionController())->store($request);
            $this->fail('An unsupported action must fail validation.');
        } catch (\Illuminate\Validation\ValidationException $exception) {
            $this->assertArrayHasKey('action', $exception->errors());
        }

        $this->assertSame(0, AuditEvent::where('event_type', 'report_action_clicked')->count());
    }

    public function test_failed_request_is_recorded_and_exception_is_rethrown(): void
    {
        $request = Request::create('/some-action', 'POST');
        $session = new Store('audit_test', new ArraySessionHandler(120));
        $session->start();
        $request->setLaravelSession($session);
        $this->app->instance('request', $request);

        try {
            (new AuditRequest())->handle($request, function () {
                throw new \RuntimeException('internal detail');
            });
            $this->fail('The original exception should be rethrown.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('internal detail', $exception->getMessage());
        }

        $event = AuditEvent::where('event_type', 'request_exception')->firstOrFail();
        $this->assertSame(500, (int) $event->response_status);
        $this->assertStringNotContainsString('internal detail', $event->description);
    }

    public function test_report_visit_records_only_safe_date_filters(): void
    {
        $request = Request::create('/admin/report/sales?startdate=2026-12-01&enddate=2026-12-07&token=secret', 'GET');
        $session = new Store('audit_test', new ArraySessionHandler(120));
        $session->start();
        $request->setLaravelSession($session);
        $route = new Route('GET', '/admin/report/sales', []);
        $route->name('admin.report.sales');
        $route->bind($request);
        $request->setRouteResolver(function () use ($route) {
            return $route;
        });
        $this->app->instance('request', $request);

        (new AuditRequest())->handle($request, function () {
            return response('ok');
        });

        $event = AuditEvent::where('event_type', 'page_visit')->firstOrFail();
        $values = json_decode($event->new_values, true);
        $this->assertSame('2026-12-01', $values['report_date_filters']['startdate']);
        $this->assertSame('2026-12-07', $values['report_date_filters']['enddate']);
        $this->assertStringNotContainsString('secret', $event->new_values);
        $this->assertStringNotContainsString('secret', $event->url);
    }

    public function test_password_reset_tokens_are_not_logged_in_urls(): void
    {
        $request = Request::create('/reset-password/private-token', 'GET');
        $route = new Route('GET', '/reset-password/{token}', []);
        $route->bind($request);
        $request->setRouteResolver(function () use ($route) {
            return $route;
        });

        $safeUrl = app(AuditTrail::class)->safeUrl($request);
        $this->assertStringNotContainsString('private-token', $safeUrl);
        $this->assertStringContainsString('[REDACTED]', $safeUrl);
    }

    public function test_guest_cart_and_visits_remain_guest_after_session_regeneration_and_login(): void
    {
        $session = new Store('audit_test', new ArraySessionHandler(120));
        $session->start();
        $request = Request::create('/add-to-cart', 'POST');
        $request->setLaravelSession($session);
        $route = new Route('POST', '/add-to-cart', []);
        $route->name('cart.add');
        $route->bind($request);
        $request->setRouteResolver(function () use ($route) {
            return $route;
        });
        $this->app->instance('request', $request);

        (new AuditRequest())->handle($request, function ($request) {
            $request->session()->put('cart', [['product_id' => 12, 'qty' => 2, 'price' => 100]]);
            return response('ok');
        });

        $guestEvent = AuditEvent::where('event_type', 'cart_changed')->firstOrFail();
        $oldSessionId = $session->getId();
        $session->migrate(true);
        $this->assertNotSame($oldSessionId, $session->getId());

        $user = new User(['name' => 'Maria', 'email' => 'maria@example.com']);
        $user->id = 123;
        Auth::setUser($user);
        (new LinkAuditSession())->handle(new Login('web', $user, false));

        $guestEvent->refresh();
        $this->assertNull($guestEvent->actor_id);
        $this->assertSame('Guest', $guestEvent->actor_name);
        $this->assertSame(123, (int) $guestEvent->session_owner_id);
        $this->assertSame(2, json_decode($guestEvent->new_values, true)[0]['quantity']);
        $this->assertSame(123, (int) AuditEvent::where('event_type', 'login')->firstOrFail()->actor_id);
    }
}

class AuditTestItem extends Model
{
    use SoftDeletes;

    public function tags()
    {
        return $this->belongsToMany(AuditTestTag::class, 'audit_test_item_tag', 'item_id', 'tag_id');
    }

    protected $table = 'audit_test_items';
    protected $guarded = [];
}

class AuditTestTag extends Model
{
    protected $table = 'audit_test_tags';
    public $timestamps = false;
}
