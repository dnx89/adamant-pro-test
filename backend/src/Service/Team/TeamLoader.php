<?php

declare(strict_types=1);

namespace App\Service\Team;

use App\Dto\Import\Team\TeamFileMemberDto;
use App\Entity\TeamMember;
use App\Repository\TeamMemberRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Serializer\SerializerInterface;

/**
 * Creates the chat's team from the task's JSON file. A team that already has members is left as it
 * is.
 */
final class TeamLoader
{
    public function __construct(
        private readonly SerializerInterface $serializer,
        private readonly TeamMemberRepository $members,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @return bool whether the members were created
     */
    public function load(string $teamJson): bool
    {
        /** @var list<TeamFileMemberDto> $team */
        $team = $this->serializer->deserialize($teamJson, TeamFileMemberDto::class . '[]', 'json');

        if ($this->members->count([]) > 0) {
            return false;
        }

        foreach ($team as $member) {
            $this->entityManager->persist(new TeamMember($member->id, $member->name, $member->role));
        }
        $this->entityManager->flush();

        return true;
    }
}
