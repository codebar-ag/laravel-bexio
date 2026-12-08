<?php

use CodebarAg\Bexio\BexioConnector;
use CodebarAg\Bexio\Dto\Invoices\InvoiceDTO;
use CodebarAg\Bexio\Dto\Invoices\InvoicePositionDTO;
use CodebarAg\Bexio\Dto\ItemPositions\Abstractions\InvoicePositionDTO as NewInvoicePositionDTO;
use CodebarAg\Bexio\Dto\OAuthConfiguration\ConnectWithToken;
use CodebarAg\Bexio\Enums\Accounts\AccountTypeEnum;
use CodebarAg\Bexio\Requests\Accounts\FetchAListOfAccountsRequest;
use CodebarAg\Bexio\Requests\BankAccounts\FetchAListOfBankAccountsRequest;
use CodebarAg\Bexio\Requests\Contacts\FetchAListOfContactsRequest;
use CodebarAg\Bexio\Requests\Currencies\FetchAListOfCurrenciesRequest;
use CodebarAg\Bexio\Requests\Invoices\CreateAnInvoiceRequest;
use CodebarAg\Bexio\Requests\Languages\FetchAListOfLanguagesRequest;
use CodebarAg\Bexio\Requests\PaymentTypes\FetchAListOfPaymentTypesRequest;
use CodebarAg\Bexio\Requests\Taxes\FetchAListOfTaxesRequest;
use CodebarAg\Bexio\Requests\Units\FetchAListOfUnitsRequest;
use CodebarAg\Bexio\Requests\Users\FetchAuthenticatedUserRequest;
use Saloon\Http\Faking\MockResponse;
use Saloon\Laravel\Saloon;

it('can perform the request', closure: function () {
    Saloon::fake([
        CreateAnInvoiceRequest::class => MockResponse::fixture('Invoices/create-an-invoice'),
        FetchAListOfContactsRequest::class => MockResponse::fixture('Contacts/fetch-a-list-of-contacts'),
        FetchAuthenticatedUserRequest::class => MockResponse::fixture('Users/fetch-authenticated-user'),
        FetchAListOfLanguagesRequest::class => MockResponse::fixture('Languages/fetch-a-list-of-languages'),
        FetchAListOfBankAccountsRequest::class => MockResponse::fixture('BankAccounts/fetch-a-list-of-bank-accounts'),
        FetchAListOfCurrenciesRequest::class => MockResponse::fixture('Currencies/fetch-a-list-of-currencies'),
        FetchAListOfPaymentTypesRequest::class => MockResponse::fixture('PaymentTypes/fetch-a-list-of-payment-types'),
        FetchAListOfUnitsRequest::class => MockResponse::fixture('Units/fetch-a-list-of-units'),
        FetchAListOfAccountsRequest::class => MockResponse::fixture('Accounts/fetch-a-list-of-accounts'),
        FetchAListOfTaxesRequest::class => MockResponse::fixture('Taxes/fetch-a-list-of-taxes-scoped_active-types_sales_tax'),
    ]);

    $connector = new BexioConnector(new ConnectWithToken);

    $contacts = $connector->send(new FetchAListOfContactsRequest);
    $user = $connector->send(new FetchAuthenticatedUserRequest);
    $languages = $connector->send(new FetchAListOfLanguagesRequest);
    $banks = $connector->send(new FetchAListOfBankAccountsRequest);
    $currencies = $connector->send(new FetchAListOfCurrenciesRequest);
    $paymentTypes = $connector->send(new FetchAListOfPaymentTypesRequest);
    $units = $connector->send(new FetchAListOfUnitsRequest);
    $accounts = $connector->send(new FetchAListOfAccountsRequest);
    $taxes = $connector->send(new FetchAListOfTaxesRequest(scope: 'active', types: 'sales_tax'));

    $invoice = InvoiceDTO::fromArray([
        'title' => 'Test',
        'contact_id' => $contacts->dto()->first()->id,
        'user_id' => $user->dto()->id,
        'pr_project_id' => null,
        'language_id' => $languages->dto()->first()->id,
        'bank_account_id' => $banks->dto()->first()->id,
        'currency_id' => $currencies->dto()->first()->id,
        'payment_type_id' => $paymentTypes->dto()->first()->id,
        'mwst_type' => 1,
        'mwst_is_net' => true,
        'show_position_taxes' => true,
        'is_valid_from' => now()->format('Y-m-d h:m:s'),
        'is_valid_to' => now()->addDays(5)->format('Y-m-d h:m:s'),
        'api_reference' => Str::uuid(),
        'positions' => [
            InvoicePositionDTO::fromArray([
                'type' => 'KbPositionText',
                'show_pos_nr' => true,
                'text' => Str::uuid(),
            ]),
            InvoicePositionDTO::fromArray([
                'type' => 'KbPositionCustom',
                'amount' => 1,
                'unit_id' => $units->dto()->first()->id,
                'account_id' => $accounts->dto()->filter(fn ($account) => $account->account_type === AccountTypeEnum::EARNINGS()->value)->first()->id,
                'tax_id' => $taxes->dto()->first()->id,
                'text' => Str::uuid(),
                'unit_price' => 100,
                'discount_in_percent' => '0',
            ]),
        ],
    ]);

    $response = $connector->send(new CreateAnInvoiceRequest(invoice: $invoice));

    Saloon::assertSent(CreateAnInvoiceRequest::class);

    expect($response->dto())->toBeInstanceOf(InvoiceDTO::class);
});

it('serializes typed invoice positions into an exact API payload', function (array $positions): void {
    $invoice = InvoiceDTO::fromArray([
        'title' => 'Serialization test',
        'contact_id' => 14,
        'user_id' => 1,
        'positions' => $positions,
    ]);

    $body = (new CreateAnInvoiceRequest($invoice))->defaultBody();

    expect($body['positions'])->toBeArray();

    if ($positions !== []) {
        expect($body['positions'])->toBe([[
            'type' => 'KbPositionCustom',
            'amount' => '1.000000',
            'unit_id' => 1,
            'account_id' => 1,
            'tax_id' => 1,
            'text' => 'Test position',
            'unit_price' => '2.500000',
        ]]);
    } else {
        expect($body['positions'])->toBe([]);
    }
})->with([
    'empty positions' => [[]],
    'legacy invoice position DTO' => [[
        InvoicePositionDTO::fromArray([
            'type' => 'KbPositionCustom',
            'id' => 99,
            'amount' => '1.000000',
            'unit_id' => 1,
            'account_id' => 1,
            'tax_id' => 1,
            'text' => 'Test position',
            'unit_price' => '2.500000',
        ]),
    ]],
    'current invoice position DTO' => [[
        NewInvoicePositionDTO::fromArray([
            'type' => 'KbPositionCustom',
            'id' => 99,
            'amount' => '1.000000',
            'unit_id' => 1,
            'account_id' => 1,
            'tax_id' => 1,
            'text' => 'Test position',
            'unit_price' => '2.500000',
        ]),
    ]],
]);

it('rejects unsupported invoice position types instead of leaking unfiltered fields', function (): void {
    $invoice = InvoiceDTO::fromArray([
        'title' => 'Serialization test',
        'contact_id' => 14,
        'user_id' => 1,
        'positions' => [
            InvoicePositionDTO::fromArray([
                'type' => 'UnsupportedPosition',
                'text' => 'Must not be sent',
            ]),
        ],
    ]);

    expect(fn (): array => (new CreateAnInvoiceRequest($invoice))->defaultBody())
        ->toThrow(InvalidArgumentException::class, 'Unsupported invoice position type: UnsupportedPosition');
});

it('sends only writable invoice fields that were set', function (): void {
    $invoice = InvoiceDTO::fromArray([
        'document_nr' => 'RE-00042',
        'title' => 'Whitelist test',
        'contact_id' => 14,
        'user_id' => 1,
        'contact_address_manual' => "codebar Solutions AG\nBahnhofstrasse 1",
        'viewed_by_client_at' => '2026-12-01 10:00:00',
        'positions' => [],
    ]);

    expect((new CreateAnInvoiceRequest($invoice))->defaultBody())->toBe([
        'document_nr' => 'RE-00042',
        'title' => 'Whitelist test',
        'contact_id' => 14,
        'user_id' => 1,
        'contact_address_manual' => "codebar Solutions AG\nBahnhofstrasse 1",
        'positions' => [],
    ]);
});

it('keeps the parent of nested inline invoice positions', function (): void {
    $invoice = InvoiceDTO::fromArray([
        'title' => 'Nested invoice',
        'contact_id' => 14,
        'user_id' => 1,
        'positions' => [
            NewInvoicePositionDTO::fromArray([
                'type' => 'KbPositionCustom',
                'amount' => '1.000000',
                'text' => 'Nested position',
                'unit_price' => '2.500000',
                'parent_id' => 7,
            ]),
        ],
    ]);

    expect((new CreateAnInvoiceRequest($invoice))->defaultBody()['positions'])->toEqual([[
        'type' => 'KbPositionCustom',
        'amount' => '1.000000',
        'text' => 'Nested position',
        'unit_price' => '2.500000',
        'parent_id' => 7,
    ]]);
});
