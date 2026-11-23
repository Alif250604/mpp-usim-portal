-- Runtime database account for the MPP USIM Portal (deployment guide, step "Database accounts").
--
-- Replace __DB__ with the database name and __HOST__ with the web server's host as MariaDB sees
-- it (for example 127.0.0.1), create the account first, then run this as an administrator AFTER
-- `php artisan migrate`, because table-level grants need the tables to exist.
--
--   CREATE USER 'mpp_app'@'__HOST__' IDENTIFIED BY '<generated password>';
--
-- The runtime account gets data access only (no CREATE/ALTER/DROP). Migrations use a separate
-- migration account. Append-only tables are SELECT/INSERT only, so the history they hold cannot
-- be changed or deleted through the web application's account (database report, section 10).
-- When a later migration adds a table, add a GRANT line for it here and run it again.

GRANT SELECT, INSERT, UPDATE, DELETE ON `__DB__`.`announcements` TO 'mpp_app'@'__HOST__';
GRANT SELECT, INSERT                 ON `__DB__`.`attachments` TO 'mpp_app'@'__HOST__';
GRANT SELECT, INSERT                 ON `__DB__`.`audit_logs` TO 'mpp_app'@'__HOST__';
GRANT SELECT, INSERT, UPDATE, DELETE ON `__DB__`.`cache` TO 'mpp_app'@'__HOST__';
GRANT SELECT, INSERT, UPDATE, DELETE ON `__DB__`.`cache_locks` TO 'mpp_app'@'__HOST__';
GRANT SELECT, INSERT, UPDATE, DELETE ON `__DB__`.`e_aduan` TO 'mpp_app'@'__HOST__';
GRANT SELECT, INSERT, UPDATE, DELETE ON `__DB__`.`failed_jobs` TO 'mpp_app'@'__HOST__';
GRANT SELECT, INSERT, UPDATE, DELETE ON `__DB__`.`jobs` TO 'mpp_app'@'__HOST__';
GRANT SELECT, INSERT, UPDATE, DELETE ON `__DB__`.`job_batches` TO 'mpp_app'@'__HOST__';
GRANT SELECT, INSERT, UPDATE, DELETE ON `__DB__`.`letterhead_requests` TO 'mpp_app'@'__HOST__';
GRANT SELECT                         ON `__DB__`.`migrations` TO 'mpp_app'@'__HOST__';
GRANT SELECT, INSERT, UPDATE, DELETE ON `__DB__`.`notifications` TO 'mpp_app'@'__HOST__';
GRANT SELECT, INSERT, UPDATE, DELETE ON `__DB__`.`password_reset_tokens` TO 'mpp_app'@'__HOST__';
GRANT SELECT, INSERT, UPDATE, DELETE ON `__DB__`.`proposals` TO 'mpp_app'@'__HOST__';
-- Proposal phases (20 Nov 2026): added and edited (name, dates, open or closed) through the portal, never deleted.
GRANT SELECT, INSERT, UPDATE         ON `__DB__`.`proposal_phases` TO 'mpp_app'@'__HOST__';
GRANT SELECT, INSERT                 ON `__DB__`.`proposal_reviews` TO 'mpp_app'@'__HOST__';
GRANT SELECT, INSERT, UPDATE, DELETE ON `__DB__`.`sessions` TO 'mpp_app'@'__HOST__';
-- Official forms and templates (decision 29, 23 Nov 2026): uploaded, replaced and hidden, never deleted.
GRANT SELECT, INSERT, UPDATE         ON `__DB__`.`template_documents` TO 'mpp_app'@'__HOST__';
-- MPP e-mails to students (decision 30, 24 Nov 2026): the record of what was sent to whom, never deleted.
GRANT SELECT, INSERT, UPDATE         ON `__DB__`.`email_broadcasts` TO 'mpp_app'@'__HOST__';
GRANT SELECT, INSERT, UPDATE         ON `__DB__`.`email_broadcast_recipients` TO 'mpp_app'@'__HOST__';
GRANT SELECT, INSERT, UPDATE, DELETE ON `__DB__`.`users` TO 'mpp_app'@'__HOST__';
GRANT SELECT, INSERT, UPDATE, DELETE ON `__DB__`.`volunteer_programs` TO 'mpp_app'@'__HOST__';
GRANT SELECT, INSERT, UPDATE, DELETE ON `__DB__`.`volunteer_registrations` TO 'mpp_app'@'__HOST__';
