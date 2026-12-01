<?php

namespace App\Entity;

use App\Domain\Account\MoroccanPhone;
use App\Domain\Account\UniqueEmail;
use App\Repository\UserRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Compte de la plateforme. Un même compte est passager et, dès son premier véhicule, conducteur (US-03).
 *
 * Les contraintes ci-dessous valident les corrections faites dans le back-office (US-06) ;
 * l'inscription valide ses propres données (RegistrationData).
 */
#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: '`user`')]
#[ORM\UniqueConstraint(name: 'uniq_user_email', columns: ['email'])]
#[UniqueEmail]
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::BIGINT)]
    private ?int $id = null;

    /** Toujours en minuscules, sans espaces autour (normalisé par RegisterUser). */
    #[ORM\Column(length: 180)]
    #[Assert\NotBlank(message: 'Veuillez saisir l\'email.')]
    #[Assert\Email(message: 'Cet email n\'est pas valide.')]
    #[Assert\Length(max: 180, maxMessage: 'L\'email ne doit pas dépasser {{ limit }} caractères.')]
    private string $email;

    /** Mot de passe haché. */
    #[ORM\Column(length: 255)]
    private string $password;

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank(message: 'Veuillez saisir le prénom.')]
    #[Assert\Length(max: 100, maxMessage: 'Le prénom ne doit pas dépasser {{ limit }} caractères.')]
    private string $firstName;

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank(message: 'Veuillez saisir le nom.')]
    #[Assert\Length(max: 100, maxMessage: 'Le nom ne doit pas dépasser {{ limit }} caractères.')]
    private string $lastName;

    /** Format E.164, par exemple +212612345678. */
    #[ORM\Column(length: 20)]
    #[Assert\NotBlank(message: 'Veuillez saisir le téléphone.')]
    private string $phone;

    /** @var list<string> */
    #[ORM\Column(type: Types::JSON)]
    private array $roles = [];

    /** En UTC. */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    public function __construct(
        string $email,
        string $hashedPassword,
        string $firstName,
        string $lastName,
        string $phone,
        \DateTimeImmutable $createdAt,
    ) {
        $this->email = $email;
        $this->password = $hashedPassword;
        $this->firstName = $firstName;
        $this->lastName = $lastName;
        $this->phone = $phone;
        $this->createdAt = $createdAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    /** Correction par l'administrateur (US-06) ; CorrectUser normalise ensuite la valeur. */
    public function setEmail(?string $email): void
    {
        $this->email = $email ?? '';
    }

    public function getUserIdentifier(): string
    {
        if ('' === $this->email) {
            throw new \LogicException('Un utilisateur doit avoir un email.');
        }

        return $this->email;
    }

    public function getPassword(): string
    {
        return $this->password;
    }

    public function setPassword(string $hashedPassword): void
    {
        $this->password = $hashedPassword;
    }

    public function getFirstName(): string
    {
        return $this->firstName;
    }

    public function setFirstName(?string $firstName): void
    {
        $this->firstName = $firstName ?? '';
    }

    public function getLastName(): string
    {
        return $this->lastName;
    }

    public function setLastName(?string $lastName): void
    {
        $this->lastName = $lastName ?? '';
    }

    public function getFullName(): string
    {
        return $this->firstName.' '.$this->lastName;
    }

    /**
     * Nom affiché aux autres membres (US-14, US-26) : le prénom et l'initiale du nom, par exemple « Youssef A. ».
     * L'email et le téléphone ne sont jamais publics.
     */
    public function getPublicName(): string
    {
        $initial = mb_strtoupper(mb_substr(trim($this->lastName), 0, 1));

        return '' === $initial ? $this->firstName : \sprintf('%s %s.', $this->firstName, $initial);
    }

    public function getPhone(): string
    {
        return $this->phone;
    }

    /** Correction par l'administrateur (US-06) ; CorrectUser normalise ensuite la valeur. */
    public function setPhone(?string $phone): void
    {
        $this->phone = $phone ?? '';
    }

    #[Assert\Callback]
    public function validatePhone(ExecutionContextInterface $context): void
    {
        if ('' === $this->phone || MoroccanPhone::isValid($this->phone)) {
            return;
        }

        $context->buildViolation('Saisissez un numéro de mobile marocain, par exemple 06 12 34 56 78.')
            ->atPath('phone')
            ->addViolation();
    }

    /**
     * @return list<string>
     */
    public function getRoles(): array
    {
        return array_values(array_unique([...$this->roles, 'ROLE_USER']));
    }

    /**
     * @param list<string> $roles
     */
    public function setRoles(array $roles): void
    {
        $this->roles = $roles;
    }

    /** Accès au back-office (US-04). */
    public function isAdmin(): bool
    {
        return \in_array('ROLE_ADMIN', $this->roles, true);
    }

    public function setAdmin(bool $admin): void
    {
        $roles = array_values(array_diff($this->roles, ['ROLE_ADMIN']));
        $this->roles = $admin ? [...$roles, 'ROLE_ADMIN'] : $roles;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    /**
     * Ne garde en session qu'une empreinte du hash, pas le hash lui-même (recommandation Symfony 7.3+).
     *
     * @return array<string, mixed>
     */
    public function __serialize(): array
    {
        $data = (array) $this;
        $data["\0".self::class."\0password"] = hash('crc32c', $this->password);

        return $data;
    }

    #[\Deprecated]
    public function eraseCredentials(): void
    {
        // Aucun mot de passe en clair n'est stocké sur l'entité.
    }
}
