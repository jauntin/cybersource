<?php

namespace Jauntin\CyberSource\Tests\Unit;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Jauntin\CyberSource\Api\CardNetworks;
use Jauntin\CyberSource\Api\ErrorResponse;
use Jauntin\CyberSource\Api\MicroformSessionRequest;
use Jauntin\CyberSource\Api\MicroformSessionService;
use Jauntin\CyberSource\Api\PaymentRequest;
use Jauntin\CyberSource\Api\PaymentService;
use Jauntin\CyberSource\Api\PaymentTypes;
use Jauntin\CyberSource\Api\RefundRequest;
use Jauntin\CyberSource\Api\RefundService;
use Jauntin\CyberSource\Rules\ValidTokenRule;
use Jauntin\CyberSource\Tests\TestCase;

/**
 * Golden baseline: full service flow (adapters, signer, Http client) against faked CyberSource.
 * Snapshots pin wire format and mapped results across Laravel/PHP versions.
 */
class GoldenBaselineTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-01 10:00:00');
    }

    public function test_pay_wire_format_and_result(): void
    {
        Http::fake(['*' => Http::response([
            'id' => '7000000000000000000001',
            'status' => 'AUTHORIZED',
            'reconciliationId' => 'rec-1',
            'clientReferenceInformation' => ['code' => 'REF-1'],
            'processorInformation' => ['approvalCode' => '831000'],
            'orderInformation' => ['amountDetails' => ['totalAmount' => '102.50', 'currency' => 'USD']],
        ], 201)]);

        $request = new PaymentRequest;
        $request->totalAmount = '102.50';
        $request->currency = 'USD';
        $request->referenceNumber = 'REF-1';
        $request->transientTokenJwt = 'transient.jwt.token';
        $request->companyName = 'Acme Events';
        $request->address1 = '1 Main St';
        $request->zip = '10001';
        $request->city = 'New York';
        $request->state = 'NY';
        $request->country = 'US';
        $request->firstName = 'Jane';
        $request->lastName = 'Doe';
        $request->email = 'jane@example.com';

        $result = App::make(PaymentService::class)->pay($request);

        $this->assertMatchesSnapshot(['request' => $this->sentRequest(), 'result' => (array) $result]);
    }

    public function test_refund_wire_format_and_result(): void
    {
        Http::fake(['*' => Http::response([
            'id' => '7000000000000000000002',
            'status' => 'PENDING',
            'reconciliationId' => 'rec-2',
            'clientReferenceInformation' => ['code' => 'REF-1'],
            'refundAmountDetails' => ['refundAmount' => '102.50', 'currency' => 'USD'],
        ], 201)]);

        $request = new RefundRequest;
        $request->paymentRequestId = '7000000000000000000001';
        $request->referenceNumber = 'REF-1';
        $request->currency = 'USD';
        $request->totalAmount = '102.50';

        $result = App::make(RefundService::class)->refund($request);

        $this->assertMatchesSnapshot(['request' => $this->sentRequest(), 'result' => (array) $result]);
    }

    public function test_microform_session_wire_format_and_result(): void
    {
        $captureContext = implode('.', [
            base64_encode(json_encode(['kid' => 'kid-1', 'alg' => 'RS256'])),
            base64_encode(json_encode(['ctx' => [['data' => [
                'clientLibrary' => 'https://testflex.cybersource.com/microform/bundle/v2.6.0/flex-microform.min.js',
                'clientLibraryIntegrity' => 'sha256-abc',
            ]]]])),
            'signature',
        ]);
        Http::fake(['*' => Http::response($captureContext, 201, ['Content-Type' => 'application/jwt'])]);

        $request = new MicroformSessionRequest;
        $request->targetOrigins = ['https://www.example.com'];
        $request->allowedCardNetworks = [CardNetworks::VISA, CardNetworks::MASTERCARD];
        $request->allowedPaymentTypes = [PaymentTypes::CARD];

        $result = App::make(MicroformSessionService::class)->microformSession($request);

        $this->assertMatchesSnapshot(['request' => $this->sentRequest(), 'result' => (array) $result]);
    }

    public function test_microform_session_http_error_returns_error_response(): void
    {
        Http::fake(['*' => Http::response(['message' => 'Bad request'], 400)]);

        $request = new MicroformSessionRequest;
        $request->targetOrigins = ['https://www.example.com'];
        $request->allowedCardNetworks = [CardNetworks::VISA];
        $request->allowedPaymentTypes = [PaymentTypes::CARD];

        $result = App::make(MicroformSessionService::class)->microformSession($request);

        $this->assertInstanceOf(ErrorResponse::class, $result);
        $this->assertSame(400, $result->statusCode);
    }

    public function test_valid_token_rule_messages_through_validator(): void
    {
        $expired = 'header.'.base64_encode(json_encode(['exp' => now()->timestamp - 10])).'.signature';
        $validator = Validator::make(
            ['valid' => $this->getFakeToken(), 'expired' => $expired, 'malformed' => 'not-a-token', 'empty' => ''],
            ['valid' => [new ValidTokenRule], 'expired' => [new ValidTokenRule], 'malformed' => [new ValidTokenRule], 'empty' => [new ValidTokenRule]],
        );

        $this->assertMatchesSnapshot($validator->errors()->toArray());
    }

    /**
     * @return array{method: string, url: string, headers: array<string, string>, body: mixed}
     */
    private function sentRequest(): array
    {
        $recorded = Http::recorded();
        $this->assertCount(1, $recorded);
        /** @var Request $request */
        [$request] = $recorded[0];

        // Only headers this package sets; Guzzle's User-Agent changes between versions.
        $headers = [];
        foreach (['Content-Type', 'v-c-merchant-id', 'Date', 'Digest', 'signature'] as $name) {
            if ($request->hasHeader($name)) {
                $headers[$name] = $request->header($name)[0];
            }
        }

        return [
            'method' => $request->method(),
            'url' => $request->url(),
            'headers' => $headers,
            'body' => json_decode($request->body(), true),
        ];
    }

    private function getFakeToken(): string
    {
        return implode('.', [
            base64_encode(json_encode(['kid' => 'kid-1'])),
            base64_encode(json_encode(['exp' => now()->addMinutes(10)->timestamp])),
            'signature',
        ]);
    }
}
