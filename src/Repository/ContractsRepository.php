<?php

namespace App\Repository;

use App\Entity\Contracts;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Contracts>
 */
class ContractsRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Contracts::class);
    }

    //    /**
    //     * @return Contracts[] Returns an array of Contracts objects
    //     */
    //    public function findByExampleField($value): array
    //    {
    //        return $this->createQueryBuilder('c')
    //            ->andWhere('c.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->orderBy('c.id', 'ASC')
    //            ->setMaxResults(10)
    //            ->getQuery()
    //            ->getResult()
    //        ;
    //    }

    //    public function findOneBySomeField($value): ?Contracts
    //    {
    //        return $this->createQueryBuilder('c')
    //            ->andWhere('c.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->getQuery()
    //            ->getOneOrNullResult()
    //        ;
    //    }

    /**
     * Próximo contrato pendente do mesmo cliente/lote, para encadear a assinatura.
     *
     * Escopo: mesmo CPF + mesmo birthday + não finalizado + criado na mesma janela
     * do contrato de referência. Evita arrastar contratos antigos/abandonados do CPF.
     */
    public function findNextPendingForBatch(Contracts $reference): ?Contracts
    {
        return $this->createBatchQueryBuilder($reference)
            ->andWhere('c.finish = :finish')
            ->andWhere('c.id != :id')
            ->setParameter('finish', false)
            ->setParameter('id', $reference->getId())
            ->orderBy('c.id', 'ASC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * @return Contracts[]
     */
    public function findBatchForContract(Contracts $reference): array
    {
        return $this->createBatchQueryBuilder($reference)
            ->orderBy('c.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    private function createBatchQueryBuilder(Contracts $reference): \Doctrine\ORM\QueryBuilder
    {
        $window = 600; // segundos (±10 min)
        $createdAt = $reference->getCreatedAt();

        return $this->createQueryBuilder('c')
            ->andWhere('c.cpf = :cpf')
            ->andWhere('c.birthday = :birthday')
            ->andWhere('c.createdAt BETWEEN :from AND :to')
            // A canceled contract (e.g. the source system replaced/superseded it
            // before the client got to sign it) must never be offered up for
            // signature nor block/skip the chain — it's simply excluded from the
            // batch, same as if it had never existed.
            ->andWhere('c.canceled = false')
            ->setParameter('cpf', $reference->getCpf())
            // Explicit DATE type: without it, Doctrine infers a \DateTime
            // parameter as a full DATETIME. That silently breaks this
            // comparison for any birthday whose hydrated wall-clock time
            // isn't midnight — which happens for dates that land on a
            // Brazilian DST "spring forward" transition (e.g. 1988-10-16),
            // where local 00:00:00 doesn't exist and PHP normalizes it to
            // 01:00:00 in the shifted offset. The mismatched time component
            // then makes `birthday = :birthday` match nothing, emptying the
            // batch and making a fully-unsigned contract look complete.
            ->setParameter('birthday', $reference->getBirthday(), Types::DATE_MUTABLE)
            ->setParameter('from', $createdAt->modify("-{$window} seconds"))
            ->setParameter('to', $createdAt->modify("+{$window} seconds"));
    }

    public function save(Contracts $contracts):void
    {
        $this->getEntityManager()->persist($contracts);
        $this->getEntityManager()->flush();
    }
}
