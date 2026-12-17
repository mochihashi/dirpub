# はじめに

dirpubは、ディレクトリにファイルを置くだけでWebサイトになるツールです。
データベースなし、プラグインなし、PHPだけで動作します。文字コードはUTF-8です。

## 仕組み

```
yoursite/
  .htaccess        全リクエストを .dirpub/index.php へ転送
  .dirpub/         プログラム本体（共有本体へのシンボリックリンク可）
  .config.php      サイトごとの設定
  custom.css       サイトごとのCSS上書き（任意）
  .index.txt       一覧の定義（任意）
  getting-started.md
  guide/
    .index.txt
    index-format.md
```

- ディレクトリ名・ファイル名（拡張子を除く）がそのままURLのslugになります
  - 例：`guide/index-format.md` → `/guide/index-format`
- ディレクトリ直下のフォルダがヘッダーのナビゲーションになります
- パンくずリスト、親ディレクトリへのサイドメニューは自動生成されます
- `?sitemap` を付けるとサイトマップが表示されます

## 対応ファイル

- `.md` … Markdownとして整形表示（このページのように）
- `.txt` … プレーンテキストとして表示（長い行は折り返し）
- `.csv` / `.tsv` … 表として表示
- `.htm` / `.html` … レイアウトの中に本文を取り込んで表示
- 画像（`.jpg` `.png` など）… 一覧にサムネイル表示、クリックで拡大

一覧のカードには、本文冒頭の抜粋が自動で表示されます。

## 一覧の表示名と順番

同じディレクトリの `.index.txt` で指定できます。詳しくは
「ガイド」の「.index.txt の書き方」を読んでください。

## ソースコード

[GitHub: mochihashi/dirpub](https://github.com/mochihashi/dirpub) で公開しています。
設置方法はリポジトリの `docs/INSTALL.md` を参照してください。
