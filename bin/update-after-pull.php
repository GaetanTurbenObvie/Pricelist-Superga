<?php

declare(strict_types=1);

use Symfony\Component\Dotenv\Dotenv;

$projectDir = dirname(__DIR__);
$autoload = $projectDir.'/vendor/autoload.php';
if (!is_file($autoload)) {
    fwrite(STDERR, "Installation initiale requise : lancez d’abord composer install.\n");
    exit(1);
}

require $autoload;
(new Dotenv())->bootEnv($projectDir.'/.env');
if ('dev' !== ($_SERVER['APP_ENV'] ?? $_ENV['APP_ENV'] ?? '')) {
    fwrite(STDERR, "La mise à jour automatique est réservée à un environnement local de recette (APP_ENV=dev).\n");
    exit(1);
}

$marker = $projectDir.'/var/update-after-pull.pending';
if (!is_dir(dirname($marker)) && !mkdir(dirname($marker), 0775, true) && !is_dir(dirname($marker))) {
    fwrite(STDERR, "Impossible de créer le dossier var/.\n");
    exit(1);
}
if (false === file_put_contents($marker, "Mise à jour inachevée. Exécuter php bin/update-after-pull.php.\n")) {
    fwrite(STDERR, "Impossible de créer le témoin de mise à jour dans var/.\n");
    exit(1);
}

// Les sous-processus doivent utiliser le même environnement de recette que ce script.
putenv('APP_ENV=dev');
putenv('APP_DEBUG=1');
putenv('SYMFONY_DOTENV_VARS');

$commands = [
    'composer install --no-interaction',
    escapeshellarg(PHP_BINARY).' bin/console doctrine:migrations:migrate --no-interaction --env=dev',
    escapeshellarg(PHP_BINARY).' bin/console cache:clear --env=dev',
];
foreach ($commands as $command) {
    fwrite(STDOUT, "\nMise à jour : $command\n");
    $process = proc_open($command, [STDIN, STDOUT, STDERR], $pipes, $projectDir);
    if (!\is_resource($process) || 0 !== proc_close($process)) {
        fwrite(STDERR, "\nÉCHEC : mise à jour inachevée. Corrigez l’erreur puis exécutez php bin/update-after-pull.php.\n");
        exit(1);
    }
}

if (!unlink($marker)) {
    fwrite(STDERR, "Mise à jour effectuée, mais suppression du témoin impossible : var/update-after-pull.pending.\n");
    exit(1);
}
fwrite(STDOUT, "\nMise à jour de recette terminée.\n");
