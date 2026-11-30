<?php

declare(strict_types=1);

namespace Stejac\GuardedChatBundle\Tests\Unit\DependencyInjection;

use Doctrine\Bundle\DoctrineBundle\DependencyInjection\DoctrineExtension;
use PHPUnit\Framework\TestCase;
use Stejac\GuardedChatBundle\GuardedChatBundle;
use Symfony\Bundle\FrameworkBundle\DependencyInjection\FrameworkExtension;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;

final class DoctrineMappingPrependTest extends TestCase
{
    public function testEntityMappingIsPrependedWithoutTheDeprecatedAlias(): void
    {
        $mapping = $this->prependedGuardedChatMapping();

        self::assertSame('Stejac\GuardedChatBundle\Entity', $mapping['prefix']);
        self::assertArrayNotHasKey('alias', $mapping, 'DoctrineBundle 3.4 deprecates mapping aliases; ORM 3 ignores them.');
    }

    /**
     * @return array<string, mixed>
     */
    private function prependedGuardedChatMapping(): array
    {
        $builder = new ContainerBuilder();
        $builder->setParameter('kernel.bundles', ['DoctrineBundle' => DoctrineExtension::class]);
        $builder->setParameter('kernel.environment', 'test');
        $builder->setParameter('kernel.build_dir', sys_get_temp_dir());
        $builder->registerExtension(new FrameworkExtension());
        $builder->registerExtension(new DoctrineExtension());

        $extension = (new GuardedChatBundle())->getContainerExtension();
        self::assertInstanceOf(PrependExtensionInterface::class, $extension);
        $extension->prepend($builder);

        /** @var list<array{orm?: array{mappings?: array<string, array<string, mixed>>}}> $configs */
        $configs = $builder->getExtensionConfig('doctrine');
        foreach ($configs as $config) {
            if (isset($config['orm']['mappings']['GuardedChat'])) {
                return $config['orm']['mappings']['GuardedChat'];
            }
        }

        self::fail('The bundle prepended no GuardedChat mapping.');
    }
}
