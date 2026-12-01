<?php

namespace Jauntin\CyberSource\Tests\Unit\Testing;

use Jauntin\CyberSource\Testing\MocksPaymentServices;
use Jauntin\CyberSource\Tests\TestCase;
use ReflectionClass;

class MocksPaymentServicesTest extends TestCase
{
    use MocksPaymentServices;

    public function test_mock_payment_services_declares_no_phantom_classes(): void
    {
        $before = get_declared_classes();

        $this->mockPaymentServices();

        $phantoms = array_filter(
            array_diff(get_declared_classes(), $before),
            fn (string $class) => str_starts_with($class, 'Jauntin\\CyberSource\\')
                && ! str_starts_with((string) (new ReflectionClass($class))->getFileName(), dirname(__DIR__, 3).'/src/'),
        );
        $this->assertSame([], array_values($phantoms));
    }
}
