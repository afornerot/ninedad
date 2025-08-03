<?php

namespace App\EventListener;

use App\Entity\Project;
use App\Entity\ProjectTimeline;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Symfony\Bundle\SecurityBundle\Security;

#[AsDoctrineListener(event: 'onFlush')]
class ProjectListener
{
    public function __construct(
        private readonly Security $security,
    ) {
    }

    public function onFlush(OnFlushEventArgs $args): void
    {
        $em = $args->getObjectManager();
        if (!$em instanceof EntityManagerInterface) {
            return;
        }
        $uow = $em->getUnitOfWork();

        $user = $this->security->getUser();
        if (!$user) {
            return;
        }

        foreach ($uow->getScheduledEntityInsertions() as $entity) {
            if (!$entity instanceof Project) {
                continue;
            }

            $timeline = new ProjectTimeline();
            $timeline->setProject($entity);
            $timeline->setUser($user);
            $timeline->setCreatedAt(new \DateTime());
            $timeline->setDescription(['created' => true]);

            $em->persist($timeline);
            $meta = $em->getClassMetadata(ProjectTimeline::class);
            $uow->computeChangeSet($meta, $timeline);
        }

        foreach ($uow->getScheduledEntityUpdates() as $entity) {
            if (!$entity instanceof Project) {
                continue;
            }

            $changeSet = $uow->getEntityChangeSet($entity);
            $changes = [];

            foreach ($changeSet as $field => [$old, $new]) {
                $oldStr = $this->stringify($old);
                $newStr = $this->stringify($new);

                if ($oldStr !== $newStr) {
                    $changes[$field] = [
                        'old' => $oldStr,
                        'new' => $newStr,
                    ];
                }
            }

            if (!empty($changes)) {
                $timeline = new ProjectTimeline();
                $timeline->setProject($entity);
                $timeline->setUser($user);
                $timeline->setCreatedAt(new \DateTime());
                $timeline->setDescription($changes);

                $em->persist($timeline);
                $meta = $em->getClassMetadata(ProjectTimeline::class);
                $uow->computeChangeSet($meta, $timeline);
            }
        }

        foreach ($uow->getScheduledCollectionUpdates() as $col) {
            $owner = $col->getOwner();

            if (!$owner instanceof Project) {
                continue;
            }

            $mapping = $col->getMapping();
            $fieldName = $mapping['fieldName'];

            $added = $col->getInsertDiff();
            $removed = $col->getDeleteDiff();

            $changes = [];

            foreach ($added as $addedEntity) {
                $changes[$fieldName.'_added'][] = $this->stringify($addedEntity);
            }

            foreach ($removed as $removedEntity) {
                $changes[$fieldName.'_removed'][] = $this->stringify($removedEntity);
            }

            if (!empty($changes)) {
                $timeline = new ProjectTimeline();
                $timeline->setProject($owner);
                $timeline->setUser($user);
                $timeline->setCreatedAt(new \DateTime());
                $timeline->setDescription($changes);

                $em->persist($timeline);
                $meta = $em->getClassMetadata(ProjectTimeline::class);
                $uow->computeChangeSet($meta, $timeline);
            }
        }
    }

    private function stringify(mixed $value): string
    {
        if (is_null($value)) {
            return 'null';
        }

        if (is_scalar($value)) {
            return (string) $value;
        }

        if ($value instanceof Collection || is_array($value)) {
            $elements = [];
            foreach ($value as $item) {
                $elements[] = $this->stringify($item);
            }

            return '['.implode(', ', $elements).']';
        }

        if (is_object($value)) {
            if (method_exists($value, '__toString')) {
                return (string) $value;
            }

            foreach (['getUsername', 'getName', 'getTitle', 'getEmail', 'getId'] as $method) {
                if (method_exists($value, $method)) {
                    return (string) $value->{$method}();
                }
            }

            return get_class($value);
        }

        return json_encode($value);
    }
}
