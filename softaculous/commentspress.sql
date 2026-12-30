-- Made by bin/softaculous-sql.php. Run it again after adding a migration.
SET NAMES utf8mb4;

CREATE TABLE `configuration` (
  `id` int NOT NULL AUTO_INCREMENT,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `name` varchar(50) NOT NULL,
  `data` text NOT NULL,
  `clientId` varchar(32) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `configuration_name_unique` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `clients` (
  `id` varchar(32) NOT NULL,
  `name` varchar(191) NOT NULL,
  `slug` varchar(191) NOT NULL,
  `apiKey` varchar(64) NOT NULL,
  `allowedOrigins` text,
  `settings` text,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `clients_slug_unique` (`slug`),
  UNIQUE KEY `clients_apikey_unique` (`apiKey`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `users` (
  `id` varchar(32) NOT NULL,
  `email` varchar(191) NOT NULL,
  `displayName` varchar(191) NOT NULL,
  `displayImageUrl` varchar(500) DEFAULT NULL,
  `password` varchar(255) NOT NULL,
  `resetCode` varchar(32) DEFAULT NULL,
  `emailConfirmed` tinyint DEFAULT NULL,
  `emailCode` varchar(32) DEFAULT NULL,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `clientLevel` enum('1','2','3') NOT NULL DEFAULT '1',
  `guestEmail` varchar(191) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `users_email_unique` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `user_client_roles` (
  `userId` varchar(32) NOT NULL,
  `clientId` varchar(32) NOT NULL,
  `role` varchar(20) NOT NULL DEFAULT 'user',
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`userId`,`clientId`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `pages` (
  `id` varchar(32) NOT NULL,
  `slug` varchar(191) NOT NULL,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` datetime DEFAULT NULL,
  `lockedComments` tinyint DEFAULT NULL,
  `clientId` varchar(32) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `pages_client_slug_unique` (`clientId`,`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `threads` (
  `id` varchar(32) NOT NULL,
  `email` varchar(191) DEFAULT NULL,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  `clientId` varchar(32) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `conversations` (
  `id` int NOT NULL AUTO_INCREMENT,
  `userId` varchar(32) DEFAULT NULL,
  `threadId` varchar(32) NOT NULL,
  `message` text NOT NULL,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `FK_conversations_replyUser` (`userId`),
  KEY `FK_conversations_thread` (`threadId`),
  CONSTRAINT `FK_conversations_replyUser` FOREIGN KEY (`userId`) REFERENCES `users` (`id`),
  CONSTRAINT `FK_conversations_thread` FOREIGN KEY (`threadId`) REFERENCES `threads` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `comments` (
  `id` varchar(32) NOT NULL,
  `parentId` varchar(32) DEFAULT NULL,
  `commentText` text NOT NULL,
  `userId` varchar(32) NOT NULL,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` datetime DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `pageId` varchar(32) NOT NULL,
  `approved` tinyint DEFAULT NULL,
  `clientId` varchar(32) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_comments_pageId` (`pageId`),
  KEY `idx_comments_parentId` (`parentId`),
  KEY `idx_comments_userId` (`userId`),
  CONSTRAINT `FK_comment_page` FOREIGN KEY (`pageId`) REFERENCES `pages` (`id`),
  CONSTRAINT `FK_comment_parentComment` FOREIGN KEY (`parentId`) REFERENCES `comments` (`id`),
  CONSTRAINT `FK_user_comment` FOREIGN KEY (`userId`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `commentVotes` (
  `id` varchar(32) NOT NULL,
  `commentId` varchar(32) DEFAULT NULL,
  `value` tinyint NOT NULL,
  `userId` varchar(32) NOT NULL,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `FK_user_commentVote` (`userId`),
  KEY `FK_commentVote_comment` (`commentId`),
  CONSTRAINT `FK_commentVote_comment` FOREIGN KEY (`commentId`) REFERENCES `comments` (`id`),
  CONSTRAINT `FK_user_commentVote` FOREIGN KEY (`userId`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `flaggedComment` (
  `id` int NOT NULL AUTO_INCREMENT,
  `commentId` varchar(32) DEFAULT NULL,
  `userId` varchar(32) NOT NULL,
  `message` varchar(255) NOT NULL,
  `type` enum('spam','offensive') NOT NULL DEFAULT 'spam',
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `FK_flaggedComment_reportingUser` (`userId`),
  KEY `FK_flaggedComment_comment` (`commentId`),
  CONSTRAINT `FK_flaggedComment_comment` FOREIGN KEY (`commentId`) REFERENCES `comments` (`id`),
  CONSTRAINT `FK_flaggedComment_reportingUser` FOREIGN KEY (`userId`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `contactForms` (
  `id` int NOT NULL AUTO_INCREMENT,
  `email` varchar(191) NOT NULL,
  `subject` varchar(191) NOT NULL,
  `message` text NOT NULL,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  `clientId` varchar(32) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `schema_version` (
  `version` varchar(20) NOT NULL,
  `name` varchar(191) NOT NULL,
  `applied_at` datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`version`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `configuration` (`name`, `data`) VALUES ('manualPages', 'false');
INSERT INTO `configuration` (`name`, `data`) VALUES ('moderateComments', 'false');
INSERT INTO `configuration` (`name`, `data`) VALUES ('contactFormEmails', '[[cp_email]]');
INSERT INTO `configuration` (`name`, `data`) VALUES ('unlimitedReplies', 'false');
INSERT INTO `configuration` (`name`, `data`) VALUES ('facebookToken', '');
INSERT INTO `configuration` (`name`, `data`) VALUES ('app_secret', '[[cp_secret]]');
INSERT INTO `configuration` (`name`, `data`) VALUES ('app_mail_method', 'mail');
INSERT INTO `configuration` (`name`, `data`) VALUES ('mail_from', '[[cp_email]]');
INSERT INTO `configuration` (`name`, `data`) VALUES ('site_url', '[[softurl]]');
INSERT INTO `clients` (`id`, `name`, `slug`, `apiKey`, `allowedOrigins`, `settings`) VALUES ('[[cp_client_id]]', 'Default', 'default', '[[cp_client_key]]', '*', '{\"anonymousComments\":false,\"moderateComments\":false,\"unlimitedReplies\":false,\"theme\":\"default\",\"locale\":\"en\"}');
INSERT INTO `users` (`id`, `email`, `displayName`, `password`, `clientLevel`) VALUES ('[[cp_admin_id]]', '[[cp_email]]', '[[cp_name]]', '[[admin_pass]]', '3');
INSERT INTO `schema_version` (`version`, `name`) VALUES ('0001', 'init');
INSERT INTO `schema_version` (`version`, `name`) VALUES ('0002', 'add_comment_indexes');
INSERT INTO `schema_version` (`version`, `name`) VALUES ('0003', 'add_clients');
INSERT INTO `schema_version` (`version`, `name`) VALUES ('0004', 'add_roles');
INSERT INTO `schema_version` (`version`, `name`) VALUES ('0005', 'longer_text');
INSERT INTO `schema_version` (`version`, `name`) VALUES ('0006', 'page_clients');
INSERT INTO `schema_version` (`version`, `name`) VALUES ('0007', 'guest_email');
