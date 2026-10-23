<?php

namespace App\Command;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[AsCommand(
    name: 'app:init',
    description: 'Initialisation of the app',
)]
class InitCommand extends Command
{
    public function __construct(private readonly EntityManagerInterface $em, private readonly ParameterBagInterface $params, private readonly UserPasswordHasherInterface $passwordHasher)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $io->title('APP:INIT');
        $io->text('Initialisation of the app');
        $io->text('');

        $admins = array_map(trim(...), explode(',', $this->params->get('appAdmin')));
        foreach ($admins as $admin) {
            $user = $this->em->getRepository(\App\Entity\User::class)->findOneBy(['username' => $admin]);
            if (!$user) {
                $io->text('> Création du compte admin par defaut = '.$admin);
                $user = new User();

                $hashedPassword = $this->passwordHasher->hashPassword(
                    $user,
                    $this->params->get('appSecret')
                );

                $user->setUsername($admin);
                $user->setPassword($hashedPassword);
                $user->setAvatar('medias/avatar/admin.jpg');
                $user->setEmail($this->params->get('appNoreply'));
                $this->em->persist($user);
            }

            $user->setRoles(['ROLE_ADMIN']);
            $this->em->flush();
        }

        // Planification du rapport : ex-« #[AsCron('0 3 * * *')] » d'okvpn, désormais
        // une ligne en base exécutée par app:cron (crontab toutes les minutes).
        $cron = $this->em->getRepository(\App\Entity\Cron::class)->findOneBy(['command' => 'app:report']);
        if (!$cron) {
            $io->text('> Création du cron app:report (tous les jours à 03:00)');
            $cron = new \App\Entity\Cron();
            $cron->setCommand('app:report');
            $cron->setDescription('Rapport des projets en markdown');
            $cron->setStatut(\App\Entity\Cron::STATUT_OK);
            $cron->setNextexecdate(new \DateTime('tomorrow 03:00'));
            $cron->setRepeatcall(0);
            $cron->setRepeatexec(0);
            $cron->setRepeatinterval(86400);
            $this->em->persist($cron);
            $this->em->flush();
        }

        return Command::SUCCESS;
    }
}
