<?php

namespace App\Modules\Portal\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Queries\InvoicesOfCustomer;
use App\Modules\Platform\Actions\IssuePublicLink;
use App\Modules\Platform\Contracts\ModuleRegistry;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Settings\BusinessSettings;
use App\Modules\Portal\Data\PortalCustomer;
use App\Modules\Portal\Http\Middleware\RequirePortalCustomer;
use App\Modules\Quotes\Actions\EmailQuote;
use App\Modules\Quotes\Queries\QuotesOfCustomer;
use App\Modules\Scheduling\Queries\BookingsOfCustomer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * What a signed-in customer sees (DES-0031). Every query is limited to the
 * contacts of the customer. A quote or invoice opens on the page its email
 * links to, where it is accepted or paid.
 */
class PortalController extends Controller
{
    /**
     * The modules that have a list here.
     */
    private const array SECTIONS = ['quotes', 'billing', 'scheduling'];

    /**
     * A link made for the portal opens an old quote for this long.
     */
    private const int QUOTE_LINK_HOURS = 24;

    public function __construct(
        private readonly QuotesOfCustomer $quotes,
        private readonly InvoicesOfCustomer $invoices,
        private readonly BookingsOfCustomer $bookings,
        private readonly ModuleRegistry $modules,
        private readonly Settings $settings,
    ) {}

    /**
     * What needs the customer now: jobs to come, invoices to pay and quotes
     * to answer. Null for a module that is switched off.
     */
    public function overview(Request $request): Response
    {
        $ids = $this->customer($request)->contactIds;

        return Inertia::render('portal/public/overview', [
            ...$this->shared($request),
            'bookings' => $this->modules->isEnabled('scheduling') ? $this->bookings->upcoming($ids) : null,
            'invoices' => $this->modules->isEnabled('billing') ? $this->invoices->unpaid($ids) : null,
            'quotes' => $this->modules->isEnabled('quotes') ? $this->quotes->open($ids) : null,
        ]);
    }

    public function quotes(Request $request): Response
    {
        return Inertia::render('portal/public/quotes', [...$this->shared($request), 'quotes' => $this->quotes->page($this->customer($request)->contactIds)]);
    }

    public function invoices(Request $request): Response
    {
        return Inertia::render('portal/public/invoices', [...$this->shared($request), 'invoices' => $this->invoices->page($this->customer($request)->contactIds)]);
    }

    public function bookings(Request $request): Response
    {
        return Inertia::render('portal/public/bookings', [...$this->shared($request), 'bookings' => $this->bookings->page($this->customer($request)->contactIds)]);
    }

    public function openQuote(Request $request, int $quote, EmailQuote $emailQuote): RedirectResponse
    {
        $found = $this->quotes->find($this->customer($request)->contactIds, $quote);
        abort_if($found === null, 404);

        return redirect($emailQuote->link($found, atLeastUntil: now()->toImmutable()->addHours(self::QUOTE_LINK_HOURS))->url());
    }

    public function openInvoice(Request $request, int $invoice, IssuePublicLink $issuePublicLink): RedirectResponse
    {
        $found = $this->invoices->find($this->customer($request)->contactIds, $invoice);
        abort_if($found === null, 404);

        return redirect($issuePublicLink->handle($found, Invoice::LINK_PURPOSE)->url());
    }

    private function customer(Request $request): PortalCustomer
    {
        return RequirePortalCustomer::customerOf($request);
    }

    /**
     * @return array{customer: array{name: string|null, email: string}, sections: list<string>, contact: array{phone: string|null, email: string|null}}
     */
    private function shared(Request $request): array
    {
        $customer = $this->customer($request);

        return [
            'customer' => ['name' => $customer->name, 'email' => $customer->email],
            'sections' => array_values(array_filter(self::SECTIONS, fn (string $module): bool => $this->modules->isEnabled($module))),
            'contact' => $this->settings->get(BusinessSettings::class)->contact(),
        ];
    }
}
