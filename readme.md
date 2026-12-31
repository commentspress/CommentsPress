<p align="center">
  <img src="./images/site/logo.svg" width="96" alt="">
</p>

<h1 align="center">CommentsPress</h1>

<p align="center">
  An open-source, self-hosted Disqus alternative.<br>
  Add comments to any website with one script tag, and keep them in your own database.
</p>

<p align="center">
  <a href="https://commentspress.github.io/">Website</a> ·
  <a href="https://commentspress.github.io/docs/">Documentation</a> ·
  <a href="http://commentspress.atwebpages.com/">Demo</a> ·
  <a href="https://github.com/commentspress/CommentsPress/releases/latest">Download</a>
</p>

![Comments under an article: a guest form, a sign-in button and nested replies](./assets/screenshots/comments.png)

## Install

You need a web host with PHP 7.4 or later. The database can be MySQL, MariaDB, PostgreSQL or a SQLite file.

1. Download the [latest release](https://github.com/commentspress/CommentsPress/releases/latest) and upload it to your host.
2. Open `/install/` in your browser. It asks for the database and an admin account, and creates the rest.
3. Copy the embed code from **Sites** in the admin pages into your website:

```html
<div id="commentspress"></div>
<script src="https://comments.example.com/public/embed.js" data-client="default"></script>
```

[INSTALL.md](INSTALL.md) covers the command line, upgrades, Redis and Memcached.

## Features

**For readers**

- Nested replies, votes and reports
- Comments with an account or as a guest
- Sign-in with a password, Google, Facebook, GitHub, Microsoft or another OpenID Connect provider

**For moderators**

- A queue for new, reported and suspicious comments, with email notices
- A spam check for links, shouting and banned words
- Roles for each site: author, moderator and admin

![The admin's list of comments to review, with approve, reject and delete](./assets/screenshots/review.png)

**For site owners**

- Several websites on one install, each with its own settings, colours and allowed addresses
- Light and dark mode, and your own CSS
- A contact form, and a chat box with automatic answers
- A [REST API](GUIDE.md#rest-api-v1), with examples for [React](examples/react) and [Vue](examples/vue)

## More

- [GUIDE.md](GUIDE.md): settings, sites, roles, sign-in providers, embedding and the API
- [CONTRIBUTING.md](CONTRIBUTING.md): run it from the source code, and run the tests
- [Issues](https://github.com/commentspress/CommentsPress/issues): report a bug or suggest something

## License

MIT, see [LICENSE](LICENSE). Code taken from other projects is listed in [THIRD-PARTY-NOTICES.md](THIRD-PARTY-NOTICES.md).
