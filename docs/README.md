# dirpub

simple tool for directory publishing

ディレクトリにファイルを置くだけで、Webサイトとして表示するツール。
データベースなし、プラグインなし。PHPのみで動作する。文字コードはUTF-8。

## 仕組み

```
yoursite/
  .htaccess        全リクエストを .dirpub/index.php へ転送
  .dirpub/         プログラム本体（共有本体へのシンボリックリンク可）
  .config.php      サイトごとの設定
  custom.css       サイトごとのCSS上書き（任意）
  .index.txt       一覧の定義（任意）
  getting-started.md
  api/
    .index.txt
    posts.md
    auth.md
```

- ディレクトリ名・ファイル名（拡張子を除く）がそのままURLのslugになる
- `.md` はMarkdown、`.txt` はプレーンテキスト、`.csv` / `.tsv` は表として表示
- 画像やHTMLファイルはそのまま配信される
- ディレクトリ直下のフォルダがヘッダーのナビゲーションになる
- `?sitemap` でサイトマップ表示

## .index.txt

各ディレクトリに置くと、一覧の表示名と順番を指定できる。

```
getting-started: はじめに
api: API
```

- 行の順番がそのまま表示順
- 左がslug、右が表示名
- `.index.txt` がある場合、そこに書かれていないファイル・ディレクトリは
  一覧に表示されない（直接URLを指定すれば表示される）。
  画像フォルダやHTML一式などを置いても一覧を汚さない
- `.index.txt` がない場合は、ディレクトリ内のコンテンツファイルを
  名前順にすべて表示する。表示名はファイル先頭の `# 見出し`、
  なければファイル名から取る

ディレクトリ内に `index.md` がある場合は、その内容が一覧の前に表示される。

## 設定（.config.php）

```php
<?php
return [
    'title' => 'My Site',
    'description' => '',
    'lang' => 'ja',
];
```

## デザイン

デフォルトはシンプルなモダンデザイン（ダークモード対応）。
サイトごとのカスタマイズは `custom.css` で上書きする。

設置方法は [INSTALL.md](INSTALL.md) を参照。
