# dirpub

simple tool for directory publishing

ディレクトリにファイルを置くだけで、Webサイトとして表示するツール。
旧自作システム fidip の作り直し。データベースなし、プラグインなし。
PHPのみで動作する。文字コードはUTF-8。

## ディレクトリ構造

```
dirpub/
├── README.md              このファイル
├── app/                   サイトのテンプレート（サーバーにアップする形）
│   ├── .htaccess          全リクエストを .dirpub/index.php へ転送、ドットファイル遮断
│   ├── .dirpub/           プログラム本体（サーバーでは共有本体へのシンボリックリンク可）
│   │   ├── index.php      本体（Markdownレンダラー内蔵、1ファイル）
│   │   └── assets/
│   │       └── style.css  デフォルトデザイン（Vercel風）
│   ├── .config.php        サイトごとの設定（サイト名など）
│   ├── custom.css         サイトごとのCSS上書き（任意）
│   ├── .index.txt         一覧の定義（任意）
│   ├── favicon.png        任意（あれば自動で読み込む）
│   ├── apple-touch-icon.png  任意（同上）
│   ├── getting-started.md サンプル記事
│   └── guide/             サンプル記事（.index.txt の書式など）
│       ├── .index.txt
│       └── index-format.md
└── docs/
    ├── README.md          仕様の詳細（.index.txt の書式など）
    └── INSTALL.md         設置手順
```

サーバー上では、各サイトの `.dirpub` を共有本体へのシンボリックリンクにすることで、
本体を更新すれば全サイトに反映される。`.config.php` と `custom.css` は
サイト直下の実ファイルとして、サイトごとに持つ。

## 仕組み

- ディレクトリ名・ファイル名（拡張子を除く）がそのままURLのslugになる
- `.md` はMarkdown、`.txt` はプレーンテキスト、`.csv` / `.tsv` は表として表示
- `.htm` / `.html` はレイアウト内に埋め込んで表示（相対パスは自動補正）
- 画像はそのまま配信され、ディレクトリ内ではギャラリー表示になる
- ディレクトリ直下のフォルダがヘッダーのナビゲーションになる
- 記事ページには祖先ディレクトリの一覧がサイドメニューに出る（親→親の親の順）
- 一覧カードには本文の抜粋が付く
- `?sitemap` でサイトマップ表示
- ドットファイル（`.config.php` など）への直接アクセスは遮断される

## .index.txt

各ディレクトリに置くと、一覧の表示名と順番を指定できる。1行に1件、`slug: 表示名`。

```
getting-started: はじめに
guide: ガイド
```

- 行の順番がそのまま表示順になる
- `.index.txt` がある場合、載っていないファイル・ディレクトリは一覧に出ない
  （直接URLでは開ける。HTML+画像の構成を置きやすくするため）
- `.index.txt` が無い場合は、コンテンツファイルとディレクトリを自動で一覧表示する
  （画像だけのディレクトリはギャラリーになる）

詳しい仕様は [docs/README.md](docs/README.md)、設置手順は [docs/INSTALL.md](docs/INSTALL.md) を参照。
