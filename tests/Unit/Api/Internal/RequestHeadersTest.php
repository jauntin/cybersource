<?php

namespace Jauntin\CyberSource\Tests\Unit\Api\Internal;

use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Config;
use Jauntin\CyberSource\Api\Internal\RequestHeaders;
use Jauntin\CyberSource\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class RequestHeadersTest extends TestCase
{
    #[DataProvider('headerOutputDataProvider')]
    public function test_header_output($method, $payload)
    {
        Config::set('cybersource.run_env', 'jauntin.com');
        Config::set('cybersource.merchant_id', 'jauntin');
        Config::set('cybersource.cybersource.api_key_id', 'api_key_id');
        Config::set('cybersource.secret_key', 'secret_key');
        $this->travelTo('2023-11-20 12:11:11');
        $this->assertMatchesSnapshot(App::make(RequestHeaders::class)->generate('resourcePath', $method, $payload));
    }

    public function test_get_signature_signs_header_values_and_lists_header_names(): void
    {
        Config::set('cybersource.run_env', 'jauntin.com');
        Config::set('cybersource.merchant_id', 'jauntin');
        Config::set('cybersource.api_key_id', 'api_key_id');
        Config::set('cybersource.secret_key', base64_encode('secret'));
        $this->travelTo('2023-11-20 12:11:11');

        $headers = App::make(RequestHeaders::class)->generate('/path', RequestHeaders::METHOD_GET);

        $signed = "host: jauntin.com\ndate: Mon, 20 Nov 2023 12:11:11 GMT\nrequest-target: get /path\nv-c-merchant-id: jauntin";
        $this->assertSame(
            'keyid="api_key_id", algorithm="HmacSHA256", headers="host date request-target v-c-merchant-id", signature="'
                .base64_encode(hash_hmac('sha256', $signed, 'secret', true)).'"',
            $headers['signature'],
        );
    }

    public static function headerOutputDataProvider()
    {
        return [
            'get' => ['get', null],
            'post' => ['post', json_encode(['hello' => 'world'])],
        ];
    }
}
