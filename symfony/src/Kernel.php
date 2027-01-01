<?php

namespace App;

use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;

class Kernel extends BaseKernel
{
    use MicroKernelTrait;

    protected function build(ContainerBuilder $container): void
    {
        // Les tests réinitialisent le schéma via SchemaTool : Doctrine ORM 3.8
        // déprécie l'ancienne API de schéma (Schema::createTable) sans le drapeau.
        if ('test' === $this->environment) {
            $container->addCompilerPass(new class implements CompilerPassInterface {
                public function process(ContainerBuilder $container): void
                {
                    if ($container->hasDefinition('doctrine.orm.default_configuration')) {
                        $container->getDefinition('doctrine.orm.default_configuration')
                            ->addMethodCall('setUseSchemaEditorApi', [true]);
                    }
                }
            });
        }
    }
}
