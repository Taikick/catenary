# Changelog

## 0.4.1 — 2026-12-04

Maintenance release for the development and CI environment. Runtime code, public API, runtime requirements and analyzer minimum versions are unchanged from `v0.4.0`. The changed workflow and development lockfile are excluded from distribution archives; the shipped changes are release documentation only.
開発・CI環境の保守リリースです。実行コード・公開API・実行時の依存条件・解析器の最低バージョンは`v0.4.0`から変更しません。更新したworkflowと開発用lockfileは配布archiveの対象外で、同梱内容の変更はリリース文書のみです。

- Update the pinned GitHub Actions versions: `actions/checkout` to 7.0.1, `actions/upload-artifact` to 7.0.2, and the `shivammathur/setup-php` v2 revision.
  GitHub Actionsの固定先を更新：`actions/checkout`を7.0.1、`actions/upload-artifact`を7.0.2、`shivammathur/setup-php` v2のrevisionを更新。
- Update the development lockfile to Psalm 7.24.1 and its resolved dependencies. Consumers do not inherit the library's development lockfile.
  開発用lockfileのPsalmを7.24.1と、その解決済み依存へ更新。利用先にこの開発用lockfileを適用するものではありません。

## 0.4.0 — 2026-12-03

The PHP 8.3 runtime minimum is unchanged. Review the [migration guide](docs/migration-to-0.4.md#english) before upgrading from `v0.3.x`.
実行時の最低PHP 8.3は変更しません。`v0.3.x`から更新する場合は[移行ガイド](docs/migration-to-0.4.md)を確認してください。

### Changed behavior / 動作の変更

- `Dict::fromPairs` and `Dict::flatMap` now check every entry at runtime. An array that is not a two-element `[key, value]` pair throws `InvalidArgumentException`; an entry that is not an array, a key that is neither an integer nor a string, and a `flatMap` mapper result that is not iterable throw `TypeError`. Previously a missing element raised only a PHP warning and stored null, extra elements were ignored, and a mapper result that was not iterable raised only a warning or, for an object, had its public properties read as entries.
  `Dict::fromPairs`と`Dict::flatMap`が各項目を実行時に検査するようになりました。二要素の`[キー, 値]`でない配列は`InvalidArgumentException`です。配列でない項目、整数でも文字列でもないキー、iterableでない`flatMap`の変換結果は`TypeError`です。以前は、要素の不足はPHPの警告だけでnullを格納し、余分な要素は無視していました。iterableでない変換結果は警告だけで読み飛ばし、オブジェクトの場合は公開プロパティを項目として読んでいました。
- `Vec::flatMap` and `Stream::flatMap` now throw `TypeError` when the mapper returns a value that is not iterable; `Stream::flatMap` throws it when the traversal reaches that result. Before, both raised only a PHP warning and skipped a result such as null or a number, and read the public properties of any other object as its values.
  変換処理がiterableでない値を返した場合、`Vec::flatMap`と`Stream::flatMap`が`TypeError`を送出するようになりました。`Stream::flatMap`は、走査がその結果へ達した時点で送出します。以前はどちらも、nullや数値などの結果はPHPの警告だけで読み飛ばし、それ以外のオブジェクトは公開プロパティを値として読んでいました。
- `Vec` and `Stream` now keep and yield the original value when a callback takes its argument by reference and reassigns it, as `Dict` already did. This affects `filter`, `find`, `partition`, `uniqueBy` and `keyBy` on `Vec` and `filter` on `Stream`; the new operations behave the same way.
  コールバックが引数を参照で受け取って再代入した場合も、`Vec`と`Stream`が元の値を保持・出力するようになりました。`Dict`は以前からこの動作です。対象は`Vec`の`filter`・`find`・`partition`・`uniqueBy`・`keyBy`と`Stream`の`filter`で、新しい操作も同じ動作です。
- `json_encode` on `Vec`, `Dict` and `Option` now produces a JSON array, a JSON object and the value or null. It produced `{}` before. A `Dict` whose keys would collide or cannot be object members throws `InvalidArgumentException`.
  `Vec`・`Dict`・`Option`の`json_encode`が、それぞれJSON配列・JSONオブジェクト・値またはnullを出力するようになりました。以前は`{}`でした。キーが衝突する、またはオブジェクトのメンバーにできない`Dict`は`InvalidArgumentException`です。
- `Dict` stores values in one native array under their own keys instead of one `[key, value]` array per entry. `toPairs()`, iteration and `find` therefore build a pair when called; `toPairs()` no longer shares stored pairs. A `Dict` serialized by `v0.3.0` or earlier can no longer be unserialized and fails with an `Error`; serialized objects were never a supported storage format.
  `Dict`が、項目ごとの`[キー, 値]`配列ではなく、一つのネイティブ配列にキー自身で値を保持するようになりました。そのため`toPairs()`・走査・`find`は呼出し時に組を生成し、`toPairs()`は保持している組を共有しません。`v0.3.0`以前で`serialize()`した`Dict`は復元できず`Error`になります。シリアライズ結果は従来から保存形式として保証していません。
- `Dict::without` returns the same instance when the key is absent, and `Stream::toVec` returns the same `Vec` when the factory itself returns one. Contents are unchanged; only `===` can observe it.
  `Dict::without`はキーが未登録なら同じインスタンスを返し、`Stream::toVec`は生成処理が`Vec`そのものを返す場合に同じ`Vec`を返します。内容は変わらず、`===`でだけ観測できます。
- `Vec::uniqueBy` reports a key that is neither an integer nor a string with its own `TypeError` message; the exception type is unchanged.
  `Vec::uniqueBy`は、整数でも文字列でもないキーを専用のメッセージの`TypeError`で報告します。例外の型は変わりません。

### Added / 追加

- `Vec`: `count` with an optional predicate, `contains`, `sum`, `mkString`, `reduce`, `groupBy` returning `Dict<G, Vec<T>>`, `sortedBy`, `minBy`, `maxBy`, `reversed`, `zip`, `takeWhile`, `dropWhile` and `unique`. Ordering keys are computed once per value; numbers compare numerically, strings bytewise, and mixed, unsupported or `NAN` keys are rejected.
  `Vec`：任意の述語を取る`count`、`contains`、`sum`、`mkString`、`reduce`、`Dict<G, Vec<T>>`を返す`groupBy`、`sortedBy`、`minBy`、`maxBy`、`reversed`、`zip`、`takeWhile`、`dropWhile`、`unique`。並べ替え用のキーは各値につき一回だけ計算します。数値は数値として、文字列はバイト列として比較し、混在・非対応の型・`NAN`のキーは拒否します。
- `Option`: `getOrNull` and `getOrDefault` for nullable and default-value boundaries, and `orElse` for a lazily evaluated alternative option.
  `Option`：nullableな境界・既定値向けの`getOrNull`と`getOrDefault`、欠損時だけ代わりのOptionを評価する`orElse`。
- `Dict::fromArray` builds from a native array in one pass without intermediate pairs.
  `Dict::fromArray`は、中間の組を作らずネイティブ配列から一回の走査で構築します。
- `Stream`: `find`, `takeWhile`, `dropWhile` and lazy `chunk` yielding `Stream<Vec<T>>`.
  `Stream`：`find`、`takeWhile`、`dropWhile`、`Stream<Vec<T>>`を返す遅延の`chunk`。
- A runnable first-class collection example, `examples/first-class-collection.php`, and README guidance for domain models.
  実行できるファーストクラスコレクションの例`examples/first-class-collection.php`と、ドメインモデル向けのREADMEの説明。

### Performance / 性能

Measured with `benchmarks/run.php --size=20000 --iterations=7` against `v0.3.0` on PHP 8.5.13, macOS arm64, without OPcache or JIT; ratios are `main ÷ v0.3.0`. See `benchmarks/README.md` for the workloads, all numbers, the raw JSON and how to reproduce them. Results differ by input, size and environment.
`benchmarks/run.php --size=20000 --iterations=7`を使い、PHP 8.5.13・macOS arm64・OPcacheとJITなしで`v0.3.0`と比較しました。比は`main ÷ v0.3.0`です。測定内容・全ての数値・元のJSON・再現手順は`benchmarks/README.md`にあります。結果は入力・件数・環境によって変わります。

- A `Dict` retains about one fifth of the memory for integer keys or ordinary string keys, and about 36% for the benchmark's mix of integer keys and string keys with the same digits. Lookups of integer keys and ordinary string keys take 0.31 to 0.78 times as long, also when one integer key sits beside the string keys (0.72 to 0.78). Building from pairs takes 0.38 times as long for integer keys and 0.75 times for ordinary string keys. `toArray()` returns the stored array when no key needed escaping.
  `Dict`の保持メモリは、整数キーや通常の文字列キーで約5分の1、ベンチマークの「整数キーと同じ数字の文字列キーの混在」で約36%になりました。整数キーと通常の文字列キーの検索は0.31〜0.78倍の時間で、文字列キーに整数キーが一つ混ざる場合も0.72〜0.78倍です。組からの構築は整数キーで0.38倍、通常の文字列キーで0.75倍です。`toArray()`は、退避したキーがなければ保持している配列をそのまま返します。
- In exchange, pairs are now built on demand. A bare `toPairs()` on 20,000 entries takes 0.44 ms where `v0.3.0` handed out stored pairs in 0.03 ms, with a larger transient peak. The five existing `*_typed_keys` workloads, which convert their results with `toPairs()`, take 1.17 to 2.09 times as long; the same operations without that conversion take 0.82 to 1.26 times as long.
  その代わり、組を必要時に生成するようになりました。2万件に対する`toPairs()`単体は、保持している組をそのまま返していた`v0.3.0`の0.03ミリ秒に対して0.44ミリ秒かかり、一時的なピークも増えます。結果を`toPairs()`で変換する既存の`*_typed_keys`の5測定は1.17〜2.09倍で、同じ操作を変換なしで測ると0.82〜1.26倍です。
- Numeric codes kept as strings cost more: building a dictionary keyed only by numeric strings such as `'3'` takes 1.41 times as long, and looking up a mix of codes with and without a leading zero takes 1.23 to 1.27 times as long.
  文字列として持つ数値コードは処理が増えます。`'3'`のような数値文字列キーだけの辞書の構築は1.41倍、先頭ゼロの有無が混在するコードの検索は1.23〜1.27倍です。
- `Vec::flatMap`, `concat` and `zip` read another `Vec` from its list instead of through its iterator: `flatMap` with a mapper returning a child `Vec` takes 0.52 times as long and `concat` with a `Vec` 0.08 times. `flatMap` with a mapper returning arrays takes 1.08 times as long, because each result is checked for being a `Vec`.
  `Vec::flatMap`・`concat`・`zip`が、別の`Vec`をイテレータ経由ではなくそのリストから読むようになりました。子の`Vec`を返す`flatMap`は0.52倍、`Vec`を渡す`concat`は0.08倍の時間です。配列を返す`flatMap`は、結果が`Vec`かどうかを確かめる分だけ1.08倍です。
- `Stream` stages read their upstream directly, running one generator per stage instead of two; a full map, filter, map and fold traversal takes 0.60 times as long. `Vec::uniqueBy` takes 0.66 times as long on unique integers. `sum` checks every value's type and then adds with PHP's own summation.
  `Stream`の各段が上流を直接読むようになり、一回の走査で動くジェネレータが段ごとに二つから一つになりました。全件のmap・filter・map・foldは0.60倍の時間です。`Vec::uniqueBy`は重複のない整数で0.66倍です。`sum`は全ての値の型を確かめてから、PHP自身の合計処理で加算します。
- Operations that take a callback keep calling it directly instead of through `array_map` and similar functions: those would call the callback in PHP's coercive typing mode and warn for by-reference parameters. Collecting an iterable keeps copying each value, because `iterator_to_array`, `array_merge` and array unpacking carry references along. `Stream::flatMap` keeps yielding each inner value itself instead of delegating with `yield from`, which would also ask an inner iterator for every key.
  コールバックを受け取る操作は、`array_map`などの関数を介さず、引き続きコールバックを直接呼びます。これらの関数を介すと、コールバックがPHPの型変換を行うモードで呼ばれ、参照引数には警告が出るためです。iterableの収集も、引き続き値を一つずつ複製します。`iterator_to_array`・`array_merge`・配列の展開は参照を引き継ぐためです。`Stream::flatMap`も、`yield from`で委譲せず、内側の値を一つずつ自分で出力します。`yield from`は内側のイテレータへ各キーも要求するためです。

### Verification / 検証

- Add a reference-model test over keys that PHP arrays coerce or confuse, runtime tests for every addition, PHPStan and Psalm inference fixtures, and 21 new rejected programs.
  PHP配列が型変換・混同するキーを使う参照モデルのテスト、全ての追加に対する実行テスト、PHPStanとPsalmの推論フィクスチャ、新たな拒否プログラム21件を追加。
- Add tests that pin strict callback typing, reference detaching, value-only reading of iterables, lazy flattening and bounded memory for long pipelines; analyze the example domain classes with PHPStan and Psalm in `composer check`.
  コールバックの厳密な型検査、参照の切離し、iterableから値だけを読むこと、遅延する平坦化、長いパイプラインでのメモリ上限を固定するテストを追加。利用例のドメインクラスを`composer check`のPHPStan・Psalmの解析対象へ追加。

## 0.3.0 — 2026-11-25

Additive dictionary operations and an optional count predicate; the PHP 8.3 runtime minimum is unchanged.
辞書操作の追加と任意の件数判定述語の拡張で、実行時の最低PHP 8.3は変更しません。

- Add `Dict::groupBy` with keyed inner dictionaries, `partition` with accepted/rejected dictionaries, and eager pair-producing `flatMap` with duplicate-key rejection.
  元キーを保つ内側辞書を返す`Dict::groupBy`、合致・非合致へ分ける`partition`、組を即時展開して重複キーを拒否する`flatMap`を追加。
- Extend `Dict::count` with an optional predicate while preserving argument-free `Countable` behavior; add strict numeric `sum` and explicitly formatted `mkString`.
  引数なしのCountable動作を維持して`Dict::count`へ任意の述語を追加し、数値型だけを加算する`sum`と文字列化を明示する`mkString`を追加。
- Add `Dict::getOrDefault` for a direct default value without replacing present null, and `toArray` that rejects PHP key coercion instead of losing strict key identity.
  存在するnullを置換しない値指定の`Dict::getOrDefault`と、キー型を失わずPHPの暗黙変換を拒否する`toArray`を追加。
- Cover callback evaluation, empty/null/key boundaries, inference and misuse; add output-validated grouping, partitioning and expansion benchmarks.
  コールバック評価・空/null/キーの境界、型推論・誤用を検証し、出力の一致を確認する分類・分割・展開のベンチマークを追加。

## 0.2.0 — 2026-11-25

Additive dictionary APIs; the PHP 8.3 runtime minimum is unchanged.
辞書APIを追加するリリースで、実行時の最低PHP 8.3は変更しません。

- Add eager `Dict::filter`, short-circuit `find` / `any` / `every`, left `fold` and immutable `merge`, preserving insertion order and strict integer/string key identity.
  挿入順と整数・文字列キーの区別を保つ、即時抽出の`Dict::filter`、短絡する`find`・`any`・`every`、左畳み込みの`fold`、不変な`merge`を追加。
- Return the first matching key-value pair from `Dict::find` as `Option<array{K, V}>`, including matching null values. Predicates receive value then key; reducers receive accumulator, value and key.
  `Dict::find`は最初に一致するキーと値の組を`Option<array{K, V}>`で返し、nullの値も保持。述語は値・キー、集約は累積値・値・キーの順で呼び出す。
- Merge with explicit right-hand replacement, keeping existing key positions and appending new right-hand keys in order. Neither input is modified and result key/value types widen to include both dictionaries.
  結合は同じ型のキーを右側の値で明示置換し、既存位置と新規キーの順序を維持。両方の入力を変更せず、結果のキー型・値型は両辞書の型へ拡張。

## 0.1.0 — 2026-11-25

Initial tagged release of the framework-independent PHP collection library.
フレームワークに依存しないPHPコレクション操作ライブラリの初回タグ版です。

- Fix null-only `Option::fromNullable` and `mapNullable` inference in PHPStan and Psalm: they now infer `Option<never>`, retaining the exact fallback result type without changing runtime behavior.
  nullだけを扱う`fromNullable`・`mapNullable`を両解析器で`Option<never>`と推論するよう修正。実行時の動作を変えず、代替処理の型に不要なmixed・nullが残る問題を解消。
- Rename the development package to `catenary/collections` and its public namespace to `Catenary`, without legacy aliases. See the [migration guide](docs/migration-to-catenary.md).
  開発版をCatenaryへ改名し、旧名のaliasは設けず移行手順を公開。日本語READMEを主入口にし、英語版も整備。
- Complete bilingual parameter/return documentation and qualify PHPDoc class names; validate all named declarations in CI.
  英日説明と全引数・戻り値のdocを補完し、PHPDocのクラス名を完全修飾。CIで全宣言を検査。
- Add `Vec::find`, `any`, `every` and `last` with explicit short-circuit, empty and present-null behavior.
  短絡評価・空リスト・存在するnullを区別する`Vec::find`・`any`・`every`・`last`を追加。
- Reuse an existing immutable Vec in `fromIterable` without collecting it again. Other iterables still detach first-level references and discard keys during one eager traversal.
  `fromIterable`は既存Vecを同じインスタンスのまま再利用。他のiterableは一回の即時走査・キー破棄・第一階層の参照切離しを維持。
- Cover new query inference and misuse in PHPStan/Psalm, and benchmark early, late and absent matches plus snapshot reuse.
  新しい検索の型推論と誤用をPHPStan/Psalmで検証し、先頭・中間・末尾・欠損の検索とスナップショット再利用を測定。
- Introduce `Option`, `Vec`, `Dict` and `Stream` with covariant generics and explicit null, key and evaluation semantics.
  共変ジェネリクスと明示的なnull・キー・評価の契約を持つ4つの型を追加。
- Add runtime/property-law tests, PHPStan/Psalm inference and rejection fixtures, bilingual documentation checks, formatting, reproducible benchmarks and PHP 8.3–8.5 CI.
  実行・法則テスト、型の推論と拒否の検証、英日コメント検査、書式検査、再現可能なベンチマーク、PHP 8.3〜8.5のCIを追加。

Install the tag through the documented VCS repository. Packagist registration is a separate operation.
導入にはREADMEのVCS設定を使用します。Packagistへの登録は別の操作です。
