-- OPRAVA 2026-11-23: chýbajúci ACL zdroj 'Api:Homepage'
-- (log: Nette\InvalidStateException: Resource 'Api:Homepage' does not exist ... api/homepage/myappsettings)
-- Spustiť raz, ak zdroj v tabuľke user_resource ešte neexistuje.

INSERT INTO `user_resource` (`name`)
SELECT 'Api:Homepage' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `user_resource` WHERE `name` = 'Api:Homepage');

-- Hosť (0): nastavenia aplikácie a čítanie noviniek
INSERT INTO `user_permission` (`id_user_roles`, `id_user_resource`, `actions`)
SELECT 0, `id`, 'myappsettings,getnews' FROM `user_resource` WHERE `name` = 'Api:Homepage';

-- Správca (4): admin menu a úprava noviniek
INSERT INTO `user_permission` (`id_user_roles`, `id_user_resource`, `actions`)
SELECT 4, `id`, 'getadminmenu,updatenews' FROM `user_resource` WHERE `name` = 'Api:Homepage';

-- Admin (5): všetko (vrátane delete)
INSERT INTO `user_permission` (`id_user_roles`, `id_user_resource`, `actions`)
SELECT 5, `id`, NULL FROM `user_resource` WHERE `name` = 'Api:Homepage';
