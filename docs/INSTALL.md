# dirpub 設置手順

## 前提

- Apache（mod_rewrite 有効、`.htaccess` の上書き許可）+ PHP 8 以上
- シンボリックリンクを使う場合は `Options +FollowSymLinks` が有効なこと
  （同梱の `.htaccess` に記載済み）

## 単独サイトとして設置する場合

1. `app/` の中身を、公開したいディレクトリにコピーする
2. `.config.php` の `title` などを書き換える
3. コンテンツ（`.md` など）を置く

## 複数サイトでプログラムを共有する場合（推奨）

本体を1か所に置き、各サイトの `.dirpub` をシンボリックリンクにする。
本体を更新すれば、全サイトに自動的に反映される。

```
# 本体（例）
/home/you/dirpub/app/.dirpub/

# 各サイト
dev/
  .htaccess
  .dirpub -> /home/you/dirpub/app/.dirpub
  .config.php
  custom.css
  ...
```

```sh
cd /path/to/dev
ln -s /home/you/dirpub/app/.dirpub .dirpub
cp /home/you/dirpub/app/.htaccess .
cp /home/you/dirpub/app/.config.php .
# .config.php を編集し、コンテンツを置く
```

## Basic認証

dirpub自体は認証機能を持たない。必要な場合はサーバー側で
`.htaccess` に Basic認証を設定する（dirpubのルールより前に書く）。

## 注意

- `.config.php` や `.index.txt` などのドットファイルは、
  同梱 `.htaccess` により直接アクセスできない
  （`.dirpub/assets/` 配下のCSSのみ配信される）
- コンテンツの文字コードはUTF-8に統一すること
