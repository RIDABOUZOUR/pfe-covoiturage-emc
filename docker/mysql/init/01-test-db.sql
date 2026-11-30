-- Exécuté par l'image MySQL au premier démarrage d'un volume vide.
-- Base des tests PHPUnit (suffixe _test de Doctrine, plus un numéro par processus ParaTest).
CREATE DATABASE IF NOT EXISTS covoiturage_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT ALL PRIVILEGES ON `covoiturage\_test%`.* TO 'app'@'%';
