# v0.4.0への移行

[日本語の利用ガイド](../README.md) · [English](#english) · [変更履歴](../CHANGELOG.md)

`v0.4.0`（2026-12-03）は、`v0.3.x`から公開動作が変わるマイナーリリースです。PHPの最低バージョンは8.3のままで、実行時の外部依存はありません。パッケージ名と名前空間は変更しません。

## 依存を更新する

利用先のVCS設定を維持し、依存とlockfileを一緒に更新します。Packagistには未登録です。

```sh
composer require 'catenary/collections:^0.4.0' --no-update
composer update catenary/collections --with-dependencies
```

`^0.3.0`は`v0.4.0`を含まないため、依存指定の変更が必要です。`^0.4.0`は`0.4.x`を許可し、`0.5.0`を含みません。変更した`composer.json`と`composer.lock`をレビューし、利用先のテスト・PHPStanまたはPsalmを実行してから保存してください。配備にはレビュー済みlockfileで`composer install`を使います。

## 動作の変更を確認する

- **JSON出力**：`Vec`・`Dict`・`Option`は従来の`{}`ではなく、それぞれJSON配列・JSONオブジェクト・値またはnullを出力します。`Some(null)`と`None`はどちらもnullです。整数`1`と文字列`'1'`の両方を持つ辞書や、NULで始まるキーはJSONオブジェクトにすると`InvalidArgumentException`になります。キーの型や欠損の区別が必要なら、`toPairs()`や`fold`を使って明示形式へ変換してください。
- **入力の拒否**：`Dict::fromPairs`と`Dict::flatMap`は、位置0と1の二要素でない組を`InvalidArgumentException`、配列でない項目や整数・文字列以外のキーを`TypeError`で拒否します。各`flatMap`がiterableでない値を受け取った場合も`TypeError`です。`Stream`では走査時に送出します。警告だけで読み飛ばす挙動や、通常のオブジェクトの公開プロパティを読む挙動に依存するコードは、配列またはTraversableを返すように直してください。
- **参照引数を取るコールバック**：`Vec`の`filter`・`find`・`partition`・`uniqueBy`・`keyBy`と、`Stream::filter`は、コールバックがローカル引数へ再代入しても元の値を結果に保持します。値を変換したい場合は`map`などで明示的に返してください。要素のオブジェクトは引き続き共有されます。
- **同一インスタンスの再利用**：未登録キーを除く`Dict::without`は元の辞書を返します。`Stream::toVec`も、生成処理がVecを返す場合はそのVecを返します。値の比較とオブジェクトの`===`を区別してください。
- **内部表現と保存形式**：`v0.3.0`以前で`serialize()`したDictは新しい内部表現で復元できず、`Error`になります。必要なデータは更新前の環境で読み出し、`toPairs()`など用途に合う明示形式へ移してから更新してください。オブジェクトのシリアライズ結果は安定した保存形式ではありません。
- **性能とメモリ**：Dictは項目ごとの組を保持せず、`toPairs()`・走査・`find`で必要時に生成します。測定した入力では保持メモリや通常のキー検索が改善する一方、組の出力や一部の数値文字列キー操作は遅くなります。[測定条件と結果](../benchmarks/README.md)を確認し、利用先の処理でも計測してください。

追加APIと評価・キー・nullの詳しい契約は[API契約](contracts.md)にあります。旧パッケージ名から更新する場合は、先に[改名の移行ガイド](migration-to-catenary.md)も確認してください。

## English

`v0.4.0` (2026-12-03) is a minor release with observable changes from `v0.3.x`. PHP 8.3 remains the runtime minimum; there are no external runtime dependencies. The package name and namespace are unchanged.

Keep the consuming project's VCS repository configuration because the package is not registered on Packagist. Run the two Composer commands above, review `composer.json` and `composer.lock` together, and run the consumer's tests and PHPStan or Psalm before committing them. `^0.3.0` excludes this release; `^0.4.0` allows `0.4.x` and excludes `0.5.0`. Deploy with `composer install` using the reviewed lockfile.

- **JSON output:** `Vec`, `Dict` and `Option` encode as an array, an object, and the value or null, instead of `{}`. `Some(null)` and `None` both become null. A dictionary containing both integer `1` and string `'1'`, or a NUL-prefixed key, throws `InvalidArgumentException` when encoded as an object. Use `toPairs()` or `fold` to define an explicit format when key types or absence must be preserved.
- **Input rejection:** `Dict::fromPairs` and `Dict::flatMap` reject pairs without exactly offsets 0 and 1 with `InvalidArgumentException`, and non-array entries or non-int/string keys with `TypeError`. Every `flatMap` also rejects non-iterable mapper results with `TypeError`; a Stream throws during traversal. Return an array or Traversable rather than relying on warning-and-skip behavior or enumeration of ordinary objects' public properties.
- **Callbacks with reference parameters:** `Vec::filter`, `find`, `partition`, `uniqueBy` and `keyBy`, and `Stream::filter`, retain the original value even when a callback reassigns its local argument. Return transformed values explicitly with `map` or another mapping operation. Objects inside elements remain shared.
- **Instance reuse:** `Dict::without` returns the same dictionary when the key is absent. `Stream::toVec` returns the same Vec when its factory returns one. Distinguish value comparisons from object identity with `===`.
- **Representation and storage:** a Dict serialized with `v0.3.0` or earlier cannot be restored under the new representation and raises `Error`. Read required data in the old environment and export it to an application-defined format such as `toPairs()` before upgrading. Serialized object internals are not a supported storage format.
- **Performance and memory:** Dict no longer retains a pair per entry; `toPairs()`, iteration and `find` build pairs on demand. The measured inputs use less retained memory and have faster ordinary-key lookups, while pair exports and some numeric-string-key operations take longer. Read the [workloads and results](../benchmarks/README.md) and measure the consuming application.

See the [API contracts](contracts.md) for additions and evaluation, key and null semantics. Users migrating from the previous package name should also follow the [rename migration guide](migration-to-catenary.md#english).
