-- CommentsPress schema — PostgreSQL.
-- Standard ';'-delimited statements, no triggers: row ids are generated in PHP
-- (see generateUuid() in library/functions.php). Booleans use SMALLINT (0/1)
-- to mirror the MySQL TINYINT columns.

DROP TABLE IF EXISTS flaggedComment;
DROP TABLE IF EXISTS commentVotes;
DROP TABLE IF EXISTS comments;
DROP TABLE IF EXISTS conversations;
DROP TABLE IF EXISTS threads;
DROP TABLE IF EXISTS pages;
DROP TABLE IF EXISTS contactForms;
DROP TABLE IF EXISTS configuration;
DROP TABLE IF EXISTS users;

CREATE TABLE configuration (
  id SERIAL PRIMARY KEY,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  name VARCHAR(50) NOT NULL,
  data TEXT NOT NULL,
  UNIQUE (name)
);

CREATE TABLE contactForms (
  id SERIAL PRIMARY KEY,
  email VARCHAR(40) NOT NULL,
  subject VARCHAR(50) NOT NULL,
  message VARCHAR(255) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE users (
  id VARCHAR(32) NOT NULL PRIMARY KEY,
  email VARCHAR(40) NOT NULL,
  displayName VARCHAR(40) NOT NULL,
  displayImageUrl VARCHAR(500),
  password VARCHAR(255) NOT NULL,
  resetCode VARCHAR(32),
  emailConfirmed SMALLINT,
  emailCode VARCHAR(32),
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  clientLevel VARCHAR(1) NOT NULL DEFAULT '1' CHECK (clientLevel IN ('1','2','3')),
  UNIQUE (email)
);

CREATE TABLE pages (
  id VARCHAR(32) NOT NULL PRIMARY KEY,
  slug VARCHAR(191) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  deleted_at TIMESTAMP,
  lockedComments SMALLINT,
  UNIQUE (slug)
);

CREATE TABLE threads (
  id VARCHAR(32) NOT NULL PRIMARY KEY,
  email VARCHAR(191),
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE conversations (
  id SERIAL PRIMARY KEY,
  userId VARCHAR(32),
  threadId VARCHAR(32) NOT NULL,
  message VARCHAR(255) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT FK_conversations_replyUser FOREIGN KEY (userId) REFERENCES users(id),
  CONSTRAINT FK_conversations_thread FOREIGN KEY (threadId) REFERENCES threads(id)
);

CREATE TABLE comments (
  id VARCHAR(32) NOT NULL PRIMARY KEY,
  parentId VARCHAR(32),
  commentText TEXT NOT NULL,
  userId VARCHAR(32) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  deleted_at TIMESTAMP,
  reviewed_at TIMESTAMP,
  pageId VARCHAR(32) NOT NULL,
  approved SMALLINT,
  CONSTRAINT FK_user_comment FOREIGN KEY (userId) REFERENCES users(id),
  CONSTRAINT FK_comment_parentComment FOREIGN KEY (parentId) REFERENCES comments(id),
  CONSTRAINT FK_comment_page FOREIGN KEY (pageId) REFERENCES pages(id)
);

CREATE TABLE commentVotes (
  id VARCHAR(32) NOT NULL PRIMARY KEY,
  commentId VARCHAR(32),
  value SMALLINT NOT NULL,
  userId VARCHAR(32) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT FK_user_commentVote FOREIGN KEY (userId) REFERENCES users(id),
  CONSTRAINT FK_commentVote_comment FOREIGN KEY (commentId) REFERENCES comments(id)
);

CREATE TABLE flaggedComment (
  id SERIAL PRIMARY KEY,
  commentId VARCHAR(32),
  userId VARCHAR(32) NOT NULL,
  message VARCHAR(255) NOT NULL,
  type VARCHAR(10) NOT NULL DEFAULT 'spam' CHECK (type IN ('spam','offensive')),
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT FK_flaggedComment_reportingUser FOREIGN KEY (userId) REFERENCES users(id),
  CONSTRAINT FK_flaggedComment_comment FOREIGN KEY (commentId) REFERENCES comments(id)
);

INSERT INTO configuration (name, data) VALUES ('manualPages','false');
INSERT INTO configuration (name, data) VALUES ('moderateComments','false');
INSERT INTO configuration (name, data) VALUES ('contactFormEmails','admin@me.com,test@me.com');
INSERT INTO configuration (name, data) VALUES ('unlimitedReplies','false');
INSERT INTO configuration (name, data) VALUES ('facebookToken','');
