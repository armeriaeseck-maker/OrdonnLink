<?php

namespace App\Tests\Support;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;

final class DatabaseTestHelper
{
    private const NOM_BASE_TEST = 'ordonnlink_test';

    private function __construct()
    {
    }

    public static function reconstruireSchema(
        EntityManagerInterface $entityManager
    ): void {
        $entityManager
            ->getConfiguration()
            ->setUseSchemaEditorApi(true);

        $connection = $entityManager
            ->getConnection();

        self::verifierBaseDeTest(
            $entityManager
        );

        /*
         * Les contraintes étrangères sont temporairement
         * désactivées afin de supprimer les tables dans
         * n’importe quel ordre.
         */
        $connection->executeStatement(
            'SET FOREIGN_KEY_CHECKS = 0'
        );

        try {
            $tables = $connection
                ->executeQuery(
                    'SHOW TABLES'
                )
                ->fetchFirstColumn();

            foreach ($tables as $table) {
                if (!is_string($table)) {
                    continue;
                }

                /*
                 * Le nom provient directement de MySQL.
                 * Les éventuels accents graves sont doublés
                 * avant son insertion dans la requête.
                 */
                $nomTableSecurise = str_replace(
                    '`',
                    '``',
                    $table
                );

                $connection->executeStatement(
                    sprintf(
                        'DROP TABLE IF EXISTS `%s`',
                        $nomTableSecurise
                    )
                );
            }
        } finally {
            /*
             * Les contraintes sont toujours réactivées,
             * même lorsqu’une suppression échoue.
             */
            $connection->executeStatement(
                'SET FOREIGN_KEY_CHECKS = 1'
            );
        }

        $schemaTool = new SchemaTool(
            $entityManager
        );

        $metadata = $entityManager
            ->getMetadataFactory()
            ->getAllMetadata();

        if ($metadata === []) {
            throw new \RuntimeException(
                'Aucune métadonnée Doctrine n’a été trouvée.'
            );
        }

        $schemaTool->createSchema(
            $metadata
        );
    }

    public static function verifierBaseDeTest(
        EntityManagerInterface $entityManager
    ): void {
        $baseCourante = $entityManager
            ->getConnection()
            ->executeQuery(
                'SELECT DATABASE()'
            )
            ->fetchOne();

        if ($baseCourante !== self::NOM_BASE_TEST) {
            throw new \RuntimeException(
                sprintf(
                    'Base de test incorrecte : "%s". Base attendue : "%s".',
                    (string) $baseCourante,
                    self::NOM_BASE_TEST
                )
            );
        }
    }
}