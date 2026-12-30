<?php

namespace Tests\Feature;

use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\ExchangeRate;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Role;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\User;
use App\Modules\Inventory\Models\Item;
use App\Modules\Purchasing\Models\Supplier;
use App\Modules\Reports\Services\FinancialStatements;
use App\Modules\Reports\Services\OwnerView;
use App\Modules\Reports\Services\SheetReader;
use App\Modules\Sales\Models\Customer;
use App\Modules\Sales\Models\ItemPrice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use ZipArchive;

class ReportsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Branch $jeddah;
    private Branch $dammam;
    private Branch $aden;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-20 10:00');
        $role = (new Role)->forceFill(['name' => 'مدير النظام', 'is_system' => true]);
        $role->save();
        $this->jeddah = Branch::create(['number' => 1, 'name' => 'جدة', 'country_code' => 'SA', 'currency_code' => 'SAR', 'tax_rate' => 15, 'is_active' => true]);
        $this->dammam = Branch::create(['number' => 2, 'name' => 'الدمام', 'country_code' => 'SA', 'currency_code' => 'SAR', 'tax_rate' => 15, 'is_active' => true]);
        $this->aden = Branch::create(['number' => 3, 'name' => 'عدن', 'country_code' => 'YE', 'currency_code' => 'YER', 'tax_rate' => 0, 'is_active' => true]);
        $this->admin = User::create(['name' => 'admin', 'username' => 'admin', 'password' => 'secret123', 'role_id' => $role->id, 'all_branches' => true, 'is_active' => true, 'must_change_password' => false])->fresh();
        Setting::put('reporting_currency', 'SAR');
        $this->actingAs($this->admin)->get('/');
    }

    private function entry(Branch $b, string $date, string $debit, string $credit, string $amount): void
    {
        $id = fn ($k) => Account::where('system_key', $k)->orWhere('code', $k)->value('id');
        $this->post('journal', ['branch_id' => $b->id, 'date' => $date, 'description' => 'x', 'action' => 'post', 'lines' => [['account_id' => $id($debit), 'debit' => $amount], ['account_id' => $id($credit), 'credit' => $amount]]])->assertSessionHasNoErrors();
    }

    private function rate(string $date, string $rate): void
    {
        ExchangeRate::create(['branch_id' => $this->aden->id, 'currency_code' => 'SAR', 'effective_date' => $date, 'rate' => $rate]);
    }

    private function statements(): FinancialStatements
    {
        return app(FinancialStatements::class);
    }

    public function test_income_and_balance_for_one_branch_with_previous_year(): void
    {
        $this->entry($this->jeddah, '2025-12-31', 'cash', '3101', '1000');
        $this->entry($this->jeddah, '2025-12-31', 'cash', 'sales', '300');
        $this->entry($this->jeddah, '2026-05-01', 'cash', 'sales', '500');
        $this->entry($this->jeddah, '2026-05-02', 'cogs', 'cash', '200');
        $this->entry($this->jeddah, '2026-05-02', '5202', 'cash', '120');
        $one = Branch::whereKey($this->jeddah->id)->get();
        $i = $this->statements()->income($one, '2026-01-01', '2026-12-31');
        $this->assertSame([500.0, 300.0, 180.0], [$i['totals']['revenue']['total'], $i['gross']['total'], $i['net']['total']]);
        $b = $this->statements()->balance($one, '2026-12-31');
        $this->assertSame([1480.0, 300.0, 180.0, 1480.0, 0.0], [$b['totals']['asset']['total'], $b['prior']['total'], $b['profit']['total'], $b['claims']['total'], $b['gap']]);
    }

    public function test_consolidation_translates_eliminates_and_balances(): void
    {
        $this->rate('2026-01-01', '400');
        $this->rate('2026-07-02', '500');
        $this->entry($this->jeddah, '2026-01-01', 'cash', '3101', '1000');
        $this->entry($this->aden, '2026-01-01', 'cash', '3101', '400000');
        $this->entry($this->aden, '2026-03-01', 'cash', 'sales', '100000');
        $item = Item::create(['code' => 'A', 'name' => 'a', 'unit_id' => 1, 'reorder_level' => 0, 'is_active' => true]);
        $wh = fn ($b) => DB::table('warehouses')->where('branch_id', $b->id)->value('id');
        $this->post('adjustments', ['type' => 'in', 'warehouse_id' => $wh($this->jeddah), 'date' => '2026-02-01', 'account_id' => Account::system('opening_balance')->id, 'lines' => [['item_id' => $item->id, 'quantity' => '10', 'unit_cost' => '50']]])->assertSessionHasNoErrors();
        // تحويل مستلم في اليمن، وآخر بالطريق إلى الدمام
        $this->post('transfers', ['warehouse_id' => $wh($this->jeddah), 'to_warehouse_id' => $wh($this->aden), 'date' => '2026-03-01', 'lines' => [['item_id' => $item->id, 'quantity' => '2']]])->assertSessionHasNoErrors();
        $this->post('transfers/'.DB::table('stock_transfers')->max('id').'/receive', ['date' => '2026-03-02'])->assertSessionHasNoErrors();
        $this->post('transfers', ['warehouse_id' => $wh($this->jeddah), 'to_warehouse_id' => $wh($this->dammam), 'date' => '2026-12-01', 'lines' => [['item_id' => $item->id, 'quantity' => '3']]])->assertSessionHasNoErrors();

        $all = Branch::orderBy('number')->get();
        $i = $this->statements()->income($all, '2026-01-01', '2026-12-31', 'SAR');
        // 182 يومًا بسعر 400، و183 يومًا بسعر 500
        $average = (182 / 400 + 183 / 500) / 365;
        $this->assertSame(round(100000 * $average, 2), $i['net']['total']);

        $b = $this->statements()->balance($all, '2026-12-31', 'SAR', true);
        $this->assertSame(0.0, $b['gap']);
        $this->assertEqualsWithDelta($b['totals']['asset']['total'], $b['claims']['total'], 0.001);
        $this->assertSame(150.0, $b['elimination']['transit']);
        // 100 ريال سُجلت 40,000 ريال يمني، وقيمتها اليوم 80 ريالًا
        $this->assertSame(20.0, $b['elimination']['difference']);
        $this->assertEqualsWithDelta(100000 / 500 - round(100000 * $average, 2), $b['translation']['total'], 0.02);

        $this->post('current-branch', ['branch_id' => '']);
        $this->get('balance-sheet?to=2026-12-31')->assertOk()->assertSee('150.00')->assertDontSee('القائمة غير متوازنة');
        $this->get('income-statement?view=YER')->assertOk()->assertSee('100,000.00');
        ExchangeRate::query()->delete();
        $this->get('balance-sheet')->assertSessionHasErrors('rate');
        $this->get('balance-sheet?view=SAR')->assertOk();
    }

    public function test_aging_total_equals_ledger(): void
    {
        $c = Customer::create(['name' => 'c1', 'credit_days' => 0, 'is_active' => true, 'price_type' => 'retail']);
        $item = Item::create(['code' => 'A', 'name' => 'a', 'unit_id' => 1, 'reorder_level' => 0, 'is_active' => true]);
        $wh = DB::table('warehouses')->where('branch_id', $this->jeddah->id)->value('id');
        $this->post('adjustments', ['type' => 'in', 'warehouse_id' => $wh, 'date' => '2026-01-01', 'account_id' => Account::system('opening_balance')->id, 'lines' => [['item_id' => $item->id, 'quantity' => '10', 'unit_cost' => '1']]]);
        foreach (['2026-12-25' => '100', '2026-12-10' => '200', '2026-09-01' => '400'] as $due => $price) {
            $this->post('sales-invoices', ['branch_id' => $this->jeddah->id, 'warehouse_id' => $wh, 'customer_id' => $c->id, 'date' => '2026-08-01', 'due_date' => $due, 'currency_code' => 'SAR', 'lines' => [['item_id' => $item->id, 'quantity' => '1', 'unit_price' => $price, 'tax_rate' => '15']]])->assertSessionHasNoErrors();
        }
        $this->post('collections', ['branch_id' => $this->jeddah->id, 'customer_id' => $c->id, 'date' => '2026-12-01', 'currency_code' => 'SAR', 'account_id' => Account::system('cash')->id, 'amount' => '50'])->assertSessionHasNoErrors();
        $this->get('aging/customers')->assertOk()->assertSeeInOrder(['c1', '115.00', '230.00', '460.00', '-50.00', '755.00']);
        $this->get('aging/suppliers')->assertOk();
        $this->get('tax-report?from=2026-07-01')->assertOk()->assertSee('700.00')->assertSee('105.00');
        $this->get('/')->assertOk()->assertSee('فواتير بيع متأخرة السداد');
    }

    private function csv(string $text, string $name = 'x.csv'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $text);
    }

    private function send(string $type, UploadedFile $file)
    {
        return $this->post('import', ['branch_id' => $this->jeddah->id, 'type' => $type, 'date' => '2026-01-01', 'file' => $file]);
    }

    public function test_import_items_all_or_nothing(): void
    {
        $head = "\u{FEFF}الرمز,اسم الصنف,الوحدة,التصنيف,أرقام أخرى,سعر التجزئة,الكمية الافتتاحية,تكلفة الوحدة\n";
        $this->send('items', $this->csv($head."A-1,فحمات,حبة,فرامل,D1، D2,\"1,250.5\",١٠,50\nA1,مكرر,حبة,,,,,\nB1,فلتر,غريب,,,x,5,\n"))->assertSessionHasErrors('file');
        $this->assertSame(0, Item::count());
        $this->send('items', $this->csv($head."A-1,فحمات,حبة,فرامل,D1، D2,\"1,250.5\",١٠,50\nB1,فلتر,,,,,,\n"))->assertSessionHasNoErrors();
        $a = Item::where('code', 'A-1')->sole();
        $this->assertSame(2, $a->numbers()->count());
        $this->assertEquals(1250.5, ItemPrice::sole()->retail);
        $this->assertEquals(500, DB::table('stock_balances')->sum('value'));
        // إعادة الرفع: تحديث دون تكرار الكمية
        $this->send('items', $this->csv($head."a1,فحمات أمامية,,,,,5,50\n"))->assertSessionHasErrors('file');
        $this->send('items', $this->csv($head."a1,فحمات أمامية,,,,,,\n"))->assertSessionHasNoErrors();
        $this->assertSame([2, 'فحمات أمامية', 'A-1'], [Item::count(), $a->fresh()->name, $a->fresh()->code]);
        $this->assertNotNull($a->fresh()->category_id);
        $this->send('items', $this->csv("x,y\n1,2\n"))->assertSessionHasErrors('file');
    }

    public function test_import_parties_with_balances(): void
    {
        $head = "الاسم,الهاتف,مهلة السداد بالأيام,الرصيد الافتتاحي\n";
        $this->send('customers', $this->csv($head."عميل 1,050,30,1000\nعميل 2,,,-200\nعميل 3,,,\n"))->assertSessionHasNoErrors();
        $this->send('suppliers', $this->csv($head."مورد 1,,45,700.25\n"))->assertSessionHasNoErrors();
        $sum = fn ($k) => (float) DB::table('journal_lines')->where('account_id', Account::system($k)->id)->sum(DB::raw('debit - credit'));
        $this->assertSame([800.0, -700.25, -99.75], [$sum('receivable'), $sum('payable'), $sum('opening_balance')]);
        $this->assertSame(45, Supplier::sole()->credit_days);
        $this->send('customers', $this->csv($head."عميل 1,,,5\n"))->assertSessionHasErrors('file');
        $this->assertSame(800.0, $sum('receivable'));
        foreach (['items', 'customers', 'suppliers'] as $t) {
            $this->get("import/template/$t")->assertOk();
        }
    }

    public function test_reads_xlsx(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'x');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('xl/sharedStrings.xml', '<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><si><t>الاسم</t></si><si><r><t>عميل</t></r><r><t> 9</t></r></si></sst>');
        $zip->addFromString('xl/worksheets/sheet1.xml', '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData><row r="1"><c r="A1" t="s"><v>0</v></c><c r="C1" t="inlineStr"><is><t>الهاتف</t></is></c></row><row r="3"><c r="A3" t="s"><v>1</v></c><c r="C3"><v>5.5E+8</v></c></row></sheetData></worksheet>');
        $zip->close();
        $this->assertSame([['الاسم', '', 'الهاتف'], [], ['عميل 9', '', '550000000']], app(SheetReader::class)->rows($path, 'xlsx'));
        $this->send('customers', new UploadedFile($path, 'c.xlsx', null, null, true))->assertSessionHasNoErrors();
        $this->assertSame('550000000', Customer::where('name', 'عميل 9')->value('phone'));
        $this->send('customers', $this->csv('not a zip', 'bad.xlsx'))->assertSessionHasErrors('file');
        unlink($path);
    }

    public function test_permissions_and_pages(): void
    {
        $this->rate('2026-01-01', '400');
        $this->entry($this->jeddah, '2026-05-01', 'cash', 'sales', '500');
        $this->entry($this->aden, '2026-05-01', 'cash', 'sales', '40000');
        $this->entry($this->jeddah, '2026-05-01', 'cash', 'vat_output', '75');
        $pages = ['/', 'income-statement', 'balance-sheet', 'aging/customers', 'aging/suppliers', 'tax-report?from=2026-01-01', 'backup', 'import', 'dashboards/owner', 'dashboards/sales?period=year', 'dashboards/purchases', 'dashboards/inventory', 'dashboards/people', 'dashboards/finance?period=year', 'dashboards/finance?period=custom&from=2026-04-01&to=2026-05-02'];
        $this->post('current-branch', ['branch_id' => $this->jeddah->id]);
        foreach (['ar', 'en'] as $locale) {
            $this->post('locale', ['locale' => $locale]);
            $this->actingAs($this->admin->fresh());
            foreach ($pages as $page) {
                $html = $this->get($page)->assertOk()->getContent();
                if ($locale === 'en') {
                    $text = html_entity_decode(strip_tags(preg_replace('~<script.*?</script>~s', '', $html)));
                    $this->assertDoesNotMatchRegularExpression('/[\x{0621}-\x{064A}]/u', str_replace(['جدة', 'عدن', 'الدمام', 'العربية'], '', $text), $page);
                }
            }
        }
        $role = Role::create(['name' => 'فرع']);
        $role->syncPermissions(['reports.financial', 'import.manage', 'backup.manage']);
        $u = User::create(['name' => 'u', 'username' => 'u', 'password' => 'secret123', 'role_id' => $role->id, 'all_branches' => false, 'is_active' => true, 'must_change_password' => false]);
        $u->branches()->sync([$this->jeddah->id]);
        $this->actingAs($u->fresh());
        $this->app->forgetScopedInstances();
        $html = $this->get('income-statement?view=all')->assertOk()->assertSee('500.00')->assertDontSee('40,000')->getContent();
        // «ساعدني» فيها الحروف نفسها
        $this->assertDoesNotMatchRegularExpression('/(?<!سا)عدن/u', $html);
        $this->get('backup')->assertForbidden();
        $this->get('import')->assertForbidden();
        $this->get('/')->assertOk()->assertSee('قائمة الدخل')->assertDontSee('أرباح المبيعات');
    }

    public function test_owner_view_explains_the_book_value(): void
    {
        $this->rate('2026-01-01', '400');
        $this->entry($this->jeddah, '2025-01-01', 'cash', '3101', '100000');
        $this->entry($this->jeddah, '2025-06-01', 'cash', 'sales', '7000');
        $move = fn ($kind, $amount, $b = null) => $this->post('dashboards/owner', ['kind' => $kind, 'branch_id' => ($b ?? $this->jeddah)->id, 'account_id' => Account::system('cash')->id, 'amount' => $amount, 'date' => '2026-03-01']);
        $move('capital', '20000')->assertSessionHasNoErrors();
        $move('drawing', '5000')->assertSessionHasNoErrors();
        $move('deposit', '400000', $this->aden)->assertSessionHasNoErrors();
        $move('drawing', '-1')->assertSessionHasErrors('amount');
        // سحب سُجل خطأ ثم عُكس: لا يظهر سحبًا ولا إضافة
        $move('drawing', '900')->assertSessionHasNoErrors();
        $wrong = \App\Modules\Accounting\Models\JournalEntry::withoutGlobalScopes()->latest('id')->first();
        $this->post("journal/{$wrong->id}/reverse", ['date' => '2026-03-02'])->assertSessionHasNoErrors();
        $this->entry($this->dammam, '2026-05-01', 'cash', 'sales', '3000');
        $this->entry($this->dammam, '2026-05-01', '5202', 'cash', '1200');
        $this->entry($this->jeddah, '2026-05-01', '1201', '2201', '2500');
        $o = app(OwnerView::class)->build(Branch::orderBy('number')->get(), 'SAR', '2026-12-20');
        $this->assertEquals(['start' => 100000, 'opening' => 0, 'added' => 21000, 'drawn' => -5000, 'other' => 0, 'prior' => 7000, 'profit' => 1800, 'rounding' => 0], $o['parts']);
        $this->assertEquals([124800, 2500, false], [$o['book'], $o['owed'], $o['unbalanced']]);
        $this->assertEquals($o['book'], round(array_sum($o['wealth']) - $o['owed'], 2));
        $this->assertEquals(1800, array_sum($o['months']['series'][0]['values']));
        $this->get('dashboards/owner')->assertOk()->assertSee('124,800.00');

        // المدير العام لا يراها ما لم تُمنح له، والمالك يراها ولا يسجل قيدًا
        \App\Modules\Core\Support\DefaultRoles::install();
        foreach (['المدير العام' => [403, 200], 'المالك' => [200, 200], 'موظف مبيعات' => [403, 403]] as $name => [$owner, $finance]) {
            $u = User::create(['name' => $name, 'username' => 'u'.$owner.$finance.strlen($name), 'password' => 'secret123', 'role_id' => Role::where('name', $name)->value('id'), 'all_branches' => true, 'is_active' => true, 'must_change_password' => false]);
            $this->actingAs($u->fresh());
            $this->app->forgetScopedInstances();
            $this->get('dashboards/owner')->assertStatus($owner);
            $this->get('dashboards/finance')->assertStatus($finance);
            $name === 'المالك' && $move('capital', '5')->assertForbidden();
            // الربح لا يظهر لمن لا يملك صلاحيته
            $name === 'موظف مبيعات' && $this->get('dashboards/sales')->assertOk()->assertDontSee('ربح المبيعات');
        }
    }

    public function test_owner_page_opens_when_a_rate_is_missing(): void
    {
        $this->get('dashboards/owner')->assertOk()->assertSee('أدخل سعر صرف');
    }

    public function test_excel_template_has_separate_columns_and_makes_barcodes(): void
    {
        $file = fn ($bytes) => tap(tempnam(sys_get_temp_dir(), 'x'), fn ($p) => file_put_contents($p, $bytes));
        foreach (['items', 'customers', 'suppliers'] as $type) {
            $bytes = $this->get("import/template/$type")->assertOk()->assertHeader('Content-Disposition', "attachment; filename=\"$type-template.xlsx\"")->getContent();
            $rows = app(SheetReader::class)->rows($file($bytes), 'xlsx');
            $this->assertSame(array_values(\App\Modules\Reports\Services\Importer::COLUMNS[$type]), $rows[0]);
        }
        // قالب فارغ لا يُستورد منه شيء، والقالبان لا يتشاركان رقمًا
        $codes = function () {
            preg_match_all('/&quot;(28\d{11})&quot;|"(28\d{11})"/', $this->part($this->get('import/template/items')->getContent()), $m);

            return array_filter([...$m[1], ...$m[2]]);
        };
        [$a, $b] = [$codes(), $codes()];
        $this->assertCount(5000, $a);
        $this->assertSame([], array_intersect($a, $b));
        $this->assertSame('5901234123457', '590123412345'.\App\Modules\Inventory\Support\Barcode::check('590123412345'));

        $send = fn (string $csv) => $this->post('import', ['branch_id' => $this->jeddah->id, 'type' => 'items', 'date' => '2026-01-01', 'file' => UploadedFile::fake()->createWithContent('i.csv', "\u{FEFF}".$csv)]);
        $send("الرمز,اسم الصنف,الباركود,توليد باركود\nB1,أ,,نعم\nB2,ب,0012345678905,\nB3,ج,,\nB4,د,2899999999993,نعم\n")->assertSessionHasNoErrors();
        $code = fn ($c) => DB::table('items')->where('code', $c)->value('barcode');
        $made = $code('B1');
        $this->assertMatchesRegularExpression('/^28\d{11}$/', $made);
        $this->assertSame(['0012345678905', null, '2899999999993'], [$code('B2'), $code('B3'), $code('B4')]);
        // إعادة الاستيراد لا تغير باركودًا طُبع على البضاعة
        $send("الرمز,اسم الصنف,الباركود,توليد باركود\nB1,أ,2811111111117,نعم\n")->assertSessionHasNoErrors();
        $this->assertSame($made, $code('B1'));
        $this->assertMatchesRegularExpression('/^28\d{11}$/', $this->postJson('items/barcode')->assertOk()->json('barcode'));
    }

    private function part(string $bytes): string
    {
        $p = tempnam(sys_get_temp_dir(), 'x');
        file_put_contents($p, $bytes);
        $zip = new \ZipArchive;
        $zip->open($p);

        return $zip->getFromName('xl/worksheets/sheet1.xml');
    }

    public function test_item_photo_is_optional(): void
    {
        $unit = DB::table('units')->value('id');
        $data = ['code' => 'P1', 'name' => 'صنف', 'unit_id' => $unit, 'is_active' => 1];
        $this->post('items', $data)->assertSessionHasNoErrors();
        $item = \App\Modules\Inventory\Models\Item::where('code', 'P1')->sole();
        $this->get("items/{$item->id}/photo")->assertNotFound();
        $photo = fn () => UploadedFile::fake()->image('p.png', 2400, 1200);
        $this->put("items/{$item->id}", $data + ['photo' => $photo()])->assertSessionHasNoErrors();
        $first = $item->fresh()->photo_id;
        $r = $this->get("items/{$item->id}/photo")->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->assertSame([1200, 600], array_slice(getimagesizefromstring($r->getContent()), 0, 2));
        $this->get('items')->assertOk()->assertSee("/items/{$item->id}/photo?v=$first", false);
        $this->get("items/{$item->id}")->assertOk();
        // جلب الصورة لا يجعلها «الصفحة السابقة»
        $this->get("items/{$item->id}/photo")->assertOk();
        $this->assertStringEndsWith("items/{$item->id}", session()->previousUrl());
        $this->get("items/{$item->id}/edit")->assertOk()->assertSee('إزالة الصورة');
        // الحفظ بلا ملف يبقي الصورة، والتبديل والإزالة يحذفان القديمة
        $this->put("items/{$item->id}", $data);
        $this->assertSame($first, $item->fresh()->photo_id);
        $this->put("items/{$item->id}", $data + ['photo' => $photo()]);
        $this->assertNull(\App\Modules\Core\Models\StoredFile::find($first));
        $this->put("items/{$item->id}", $data + ['remove_photo' => 1]);
        $this->assertNull($item->fresh()->photo_id);
        $this->assertSame(0, DB::table('stored_files')->count());
        $this->put("items/{$item->id}", $data + ['photo' => UploadedFile::fake()->createWithContent('a.jpg', 'x')])->assertSessionHasErrors('photo');
    }
}
