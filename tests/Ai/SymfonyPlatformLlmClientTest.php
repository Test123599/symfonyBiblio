<?php

namespace App\Tests\Ai;

use App\Ai\Dto\AiMessage;
use App\Ai\Exception\AiProviderTimeoutException;
use App\Ai\Exception\AiProviderUnavailableException;
use App\Ai\Service\SymfonyPlatformLlmClient;
use Symfony\AI\Platform\Test\MockPlatformFactory;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpClient\Exception\TimeoutException;

final class SymfonyPlatformLlmClientTest extends KernelTestCase
{
    public function testMissingProviderIsSafeProviderUnavailable(): void
    {
        $client = new SymfonyPlatformLlmClient('llama3.2', null);

        $this->expectException(AiProviderUnavailableException::class);
        $this->expectExceptionMessage('Le service d’IA est actuellement indisponible.');
        $client->complete('system', [AiMessage::user('bonjour')]);
    }

    public function testSymfonyPlatformInvocationWorksWithMockProvider(): void
    {
        $platform = MockPlatformFactory::createPlatform('Réponse mock');
        $client = new SymfonyPlatformLlmClient('llama3.2', $platform);

        $answer = $client->complete('system', [AiMessage::user('question'), AiMessage::assistant('historique')]);

        self::assertSame('Réponse mock', $answer);
    }

    public function testSuccessfulResponseIsReturnedVerbatim(): void
    {
        $platform = MockPlatformFactory::createPlatform('Voici une réponse réelle du fournisseur.');
        $client = new SymfonyPlatformLlmClient('llama3.2', $platform);

        self::assertSame('Voici une réponse réelle du fournisseur.', $client->complete('system', [AiMessage::user('question')]));
    }

    public function testProviderErrorsAreWrappedWithoutLeakingInternals(): void
    {
        $platform = MockPlatformFactory::createPlatform(
            static function (): never { throw new \RuntimeException('SECRET_API_KEY=abc123 https://internal.example'); }
        );
        $client = new SymfonyPlatformLlmClient('llama3.2', $platform);

        try {
            $client->complete('system', [AiMessage::user('question')]);
            self::fail('Aucune erreur provider levée.');
        } catch (AiProviderUnavailableException $exception) {
            self::assertSame('Le service d’IA est actuellement indisponible.', $exception->getMessage());
            self::assertStringNotContainsString('SECRET_API_KEY', $exception->getMessage());
            self::assertStringNotContainsString('internal.example', $exception->getMessage());
            self::assertNotNull($exception->getPrevious());
        }
    }

    public function testProviderTimeoutIsMappedToTimeoutException(): void
    {
        $platform = MockPlatformFactory::createPlatform(
            static function (): never { throw new TimeoutException('Idle timeout reached for secret-internal-url'); }
        );
        $client = new SymfonyPlatformLlmClient('llama3.2', $platform);

        try {
            $client->complete('system', [AiMessage::user('question')]);
            self::fail('Aucune erreur timeout levée.');
        } catch (AiProviderTimeoutException $exception) {
            self::assertInstanceOf(AiProviderUnavailableException::class, $exception);
            self::assertStringNotContainsString('secret-internal-url', $exception->getMessage());
            self::assertNotNull($exception->getPrevious());
        }
    }

    public function testWrappedTimeoutInChainIsDetected(): void
    {
        $platform = MockPlatformFactory::createPlatform(
            static function (): never { throw new \Symfony\AI\Platform\Exception\RuntimeException('wrap', previous: new TimeoutException('timeout')); }
        );
        $client = new SymfonyPlatformLlmClient('llama3.2', $platform);

        $this->expectException(AiProviderTimeoutException::class);
        $client->complete('system', [AiMessage::user('question')]);
    }

    public function testProviderUnavailableWhenProviderThrowsUnavailable(): void
    {
        $platform = MockPlatformFactory::createPlatform(
            static function (): never { throw new AiProviderUnavailableException(new \RuntimeException('down')); }
        );
        $client = new SymfonyPlatformLlmClient('llama3.2', $platform);

        $this->expectException(AiProviderUnavailableException::class);
        $client->complete('system', [AiMessage::user('question')]);
    }

    public function testEmptyResponseIsProviderUnavailable(): void
    {
        $platform = MockPlatformFactory::createPlatform('   ');
        $client = new SymfonyPlatformLlmClient('llama3.2', $platform);

        $this->expectException(AiProviderUnavailableException::class);
        $client->complete('system', [AiMessage::user('question')]);
    }

    public function testEmptyModelIsProviderUnavailable(): void
    {
        $platform = MockPlatformFactory::createPlatform('ok');
        $client = new SymfonyPlatformLlmClient('   ', $platform);

        $this->expectException(AiProviderUnavailableException::class);
        $client->complete('system', [AiMessage::user('question')]);
    }
}
