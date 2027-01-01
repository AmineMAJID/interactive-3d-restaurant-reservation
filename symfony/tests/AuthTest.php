<?php

namespace App\Tests;

use App\Command\CreateUserCommand;
use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/** Authentification de l'employé : connexion, déconnexion, protection de /admin. */
final class AuthTest extends WebTestCase
{
    private const IDENTIFIANT = 'accueil';
    private const PASSWORD = 'mot-de-passe-securise';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();

        $em = static::getContainer()->get(EntityManagerInterface::class);
        $tool = new SchemaTool($em);
        $metadata = $em->getMetadataFactory()->getAllMetadata();
        $tool->dropSchema($metadata);
        $tool->createSchema($metadata);

        $hasher = static::getContainer()->get(UserPasswordHasherInterface::class);
        $seed = new User(self::IDENTIFIANT, '');
        $em->persist(new User(self::IDENTIFIANT, $hasher->hashPassword($seed, self::PASSWORD)));
        $em->flush();
    }

    public function testAdminRequiresLogin(): void
    {
        $this->client->request('GET', '/admin');
        self::assertResponseRedirects();

        $crawler = $this->client->followRedirect();
        self::assertSelectorExists('input[name="_username"]');
    }

    public function testLoginPageShowsFormWithCsrf(): void
    {
        $crawler = $this->client->request('GET', '/login');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('form input[name="_username"]');
        self::assertSelectorExists('form input[name="_password"]');
        self::assertSelectorExists('form input[name="_csrf_token"]');
    }

    public function testLoginThenLogout(): void
    {
        $crawler = $this->client->request('GET', '/login');
        $form = $crawler->selectButton('Se connecter')->form([
            '_username' => self::IDENTIFIANT,
            '_password' => self::PASSWORD,
        ]);
        $this->client->submit($form);
        self::assertResponseRedirects();

        $crawler = $this->client->followRedirect();
        self::assertSelectorTextContains('body', self::IDENTIFIANT);

        $this->client->clickLink('Se déconnecter');
        self::assertResponseRedirects();

        // L'espace d'administration est de nouveau inaccessible.
        $this->client->request('GET', '/admin');
        self::assertResponseRedirects();
        $crawler = $this->client->followRedirect();
        self::assertSelectorExists('input[name="_username"]');
    }

    public function testBadPasswordShowsFrenchError(): void
    {
        $crawler = $this->client->request('GET', '/login');
        $form = $crawler->selectButton('Se connecter')->form([
            '_username' => self::IDENTIFIANT,
            '_password' => 'pas-le-bon-mot-de-passe',
        ]);
        $this->client->submit($form);
        self::assertResponseRedirects();

        $crawler = $this->client->followRedirect();
        self::assertSelectorTextContains('.login-error', 'Identifiant ou mot de passe incorrect');
    }

    public function testCreateUserCommand(): void
    {
        $tester = new CommandTester(static::getContainer()->get(CreateUserCommand::class));
        $tester->execute(['identifiant' => 'soir', '--password' => 'un-long-mot-de-passe']);
        self::assertSame(0, $tester->getStatusCode());

        $user = static::getContainer()->get(UserRepository::class)->findOneBy(['identifiant' => 'soir']);
        self::assertNotNull($user);
        self::assertNotSame('un-long-mot-de-passe', $user->getPassword());
        self::assertMatchesRegularExpression('/^\$(2y|argon2i|argon2id)\$/', (string) $user->getPassword());
        self::assertContains(User::ROLE_EMPLOYEE, $user->getRoles());

        // Identifiant déjà utilisé : échec propre, pas de doublon.
        $tester->execute(['identifiant' => 'soir', '--password' => 'un-autre-mot-de-passe']);
        self::assertSame(1, $tester->getStatusCode());
    }
}
