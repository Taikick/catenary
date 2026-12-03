# コレクション操作の性能確認

```sh
composer bench
php benchmarks/run.php --size=20000 --iterations=7
php benchmarks/run.php --size=100000 --iterations=7
```

各操作でウォームアップと返却値全体の一致を確認し、奇数回の試行の中央値を出力します。PHPバージョン・OS・CPUアーキテクチャ・memory_limit・OPcache・JIT・Xdebugの設定もJSONへ記録します。

`median_additional_peak_bytes`は各試行開始時点から増えたPHPアロケータ使用量です。プロセス全体のRSS、入力全体の保存領域、別プロセスのDB読込は含みません。CIでは時間の閾値を課さず、実行と結果の一致を確認します。

## 測定する操作

| 出力キー | 入力と確認内容 |
| --- | --- |
| `unique_integer_ids` | 重複なし整数を構築し、型を区別するキーで重複排除してリストへ戻す。ネイティブループは同じ型タグ付きキーを使うがコールバック呼出しを伴わない。 |
| `map_then_take_10` | 即時変換と遅延変換が同じ先頭最大10件を返すことを確認。両方に入力Vecの構築を含む。 |
| `find_first/middle/last/missing` | 構築済みVecの先頭・中間・末尾・一致なしを検索。全件filter後のfirstと短絡するfindを比較する。 |
| `any_first/middle/last/missing` | 同じ位置の一致を存在判定。全件filter後の空判定とanyを比較する。 |
| `every_first/middle/last/missing` | 同じ位置で不一致となる全件判定。全件filter後の件数比較とeveryを比較する。missingは全件が条件を満たす。 |
| `reuse_existing_vec` | 既存VecのIteratorを再収集する場合とfromIterableで同一Vecを再利用する場合を比較。返却値全体とVecの同一性も確認する。 |
| `dict_filter_typed_keys` | 同じ数値の整数キーと文字列キーを各1件、計`2 × size`件持つ構築済み辞書から、偶数値の文字列キーだけを保持。組を直接走査するループとfilterの出力全体を照合する。 |
| `dict_find_first/middle/last/missing` | 上記辞書の文字列キーを検索し、全件filter後の先頭組と短絡findを比較。返却するキーの型も照合する。 |
| `dict_any_first/middle/last/missing` | 同じ文字列キーを存在判定し、全件filter後の空判定と短絡anyを比較する。 |
| `dict_every_first/middle/last/missing` | 同じ文字列キーで不一致となる全件判定。全件filter後の件数比較と短絡everyを比較する。 |
| `dict_merge_typed_keys` | 左`2 × size`件、右`2 × size`件。右は文字列キーだけを置換して`size`件を追加し、結果は`3 × size`件。nullによる置換・整数キーの保持・元位置・追加順を全件照合する。 |

検索・判定では入力Vecを測定区間の外で一度構築し、早期終了と入力構築のコストを分けます。末尾一致や一致なしでは全走査が必要です。先頭一致の結果だけで、通常の全操作が高速になるとは判断しません。既存Vecの再利用は定数時間ですが、元データの取得や作成まで定数時間になるわけではありません。

Dictの測定はv0.2.0で追加しました。入力Dictも測定区間外で構築し、出力の`toPairs()`は測定に含めます。mergeのネイティブループは毎回キーを符号化しますが、構築済みDictは既存の内部キーを利用します。filterのネイティブループはコールバック呼出しを伴いません。この差を含む操作単位の測定であり、速度の一般化や入力構築込みの比較には使いません。文字列キーは対応する整数キーの直後にあるため、`first`でも最初の2件を判定します。これらの試行後に両入力の不変性も確認し、v0.3.0の追加操作の試行後にはその入力辞書も再確認します。

## v0.3.0の辞書操作

以下はv0.3.0で追加した測定です。上記と同じ構築済みの`2 × size`件（整数キー・文字列キー各`size`件）の辞書を使い、型と順序を含む全出力の一致を毎回確認します。
These workloads, added in v0.3.0, use the same prebuilt dictionary with `2 × size` entries, checking every result's value, key type and ordering.

| 出力キー / Workload | 入力と確認内容 / Checks |
| --- | --- |
| `dict_group_by_typed_keys` | 値を4で割った余りを、元キーと同じ整数/文字列型のグループキーにする。最大8グループの初出順と内側の元キー・順序を照合。Group by remainder modulo 4 with distinct integer/string group keys; compare first-seen group order and all original inner keys. |
| `dict_partition_typed_keys` | 偶数値の文字列キーを合致側、それ以外を非合致側に分け、全件が一方だけへ元順序で出ることを照合。Partition even-valued string keys from all other entries and compare both ordered outputs. |
| `dict_flat_map_typed_keys` | 各組を元の組と追加の`extra:i:`/`extra:s:`キー・符号反転値へ展開して`4 × size`件を作る。重複拒否付きのネイティブループと全件照合。Expand each pair to itself and a uniquely typed extra key with negated value, yielding `4 × size` output entries. |

分類は内側のDictも`toPairs()`へ変換し、全ての出力変換を測定時間とメモリに含めます。ネイティブループはコールバックや不変コンテナを生成しないため、コンテナの生成・変換コストを含む操作単位の比較です。flatMapのネイティブ側も全出力キーを符号化して重複を検査します。計算量はgroupBy/partitionが期待O(n)、flatMapが期待O(n + m)ですが、出力を保存する領域はそれぞれO(n)、O(m)必要です。大きな入力での結果を、遅延処理やデータ取得の性能へ一般化しません。
Grouping converts each inner Dict to pairs, and all output conversions are included in timing and memory. Native loops do not allocate immutable containers or invoke callbacks, so this compares complete operations including those costs. The native flatMap loop also encodes and checks every output key for duplicates. Grouping/partitioning take expected O(n) work and O(n) output storage; flatMap takes expected O(n + m) work and O(m) output storage. These workloads do not measure lazy pipelines or source I/O.

## v0.4.0の測定 / Workloads added in v0.4.0

以下は`v0.4.0`で追加した測定です。入力はどれも測定区間の外で構築し、返却値全体の一致を毎回確認します。
These workloads were added in `v0.4.0`. Every input is built outside the measured region and every returned value is compared in full.

| 出力キー / Workload | 入力と確認内容 / Checks |
| --- | --- |
| `dict_build_integer_keys`, `dict_build_string_keys`, `dict_build_numeric_string_keys` | 重複のない整数キー（3の倍数）・文字列キー（`key:N`）・数値文字列キー（`'3'`など）を`size`件。`fromPairs`（前の二つは`fromArray`も）で構築して件数を返す。構築だけを測り、内容全体は測定区間の外で一回照合する。参照のネイティブループは型のタグ付きキーで配列を作る。Build `size` unique integer keys (multiples of three), string keys (`key:N`) or numeric string keys (such as `'3'`) with `fromPairs` (and `fromArray` for the first two), returning the size. Only construction is timed; full contents are compared once outside the timing. The native reference loop builds an array under type-tagged keys. |
| `dict_export_native_array` | 文字列キーの構築済み辞書を`toArray()`でネイティブ配列へ変換し、配列を一件ずつ複製するループと照合。Export the prebuilt string-keyed dictionary with `toArray()`, compared with a loop that copies the array entry by entry. |
| `dict_lookup_integer_keys`, `dict_lookup_string_keys` | 上と同じキーの構築済み辞書で、全キーを`has`・`getOrDefault`・`get`で一回ずつ検索。一致件数または値の合計を照合。Look every key up once with `has`, `getOrDefault` and `get` in a prebuilt dictionary, comparing the hit count or the sum of values. |
| `dict_lookup_string_keys_beside_integer_key` | 上の文字列キーの辞書に整数キーを一つ加え、全ての文字列キーを`has`・`getOrDefault`で検索。The string-keyed dictionary plus one integer key; every string key is looked up with `has` and `getOrDefault`. |
| `dict_lookup_numeric_code_keys` | 先頭ゼロ付きの6桁コード（`'000042'`）と7桁の数値文字列（`'1000043'`）を半数ずつ持つ辞書で、全キーを`has`・`getOrDefault`で検索。Half six-digit codes with leading zeros (`'000042'`) and half seven-digit numeric strings (`'1000043'`); every key is looked up with `has` and `getOrDefault`. |
| `dict_typed_keys_without_export` | 既存の`*_typed_keys`と同じ辞書・同じ5操作（filter・merge・groupBy・partition・flatMap）を、結果を`toPairs()`で変換せず件数だけ返して測る。The same dictionary and the same five operations as the existing `*_typed_keys` workloads (filter, merge, groupBy, partition, flatMap), returning only sizes instead of converting results with `toPairs()`. |
| `dict_lookup_typed_keys` | 整数キーと同じ数字の文字列キーを各`size`件持つ辞書で、全キーを`has`で検索。Look every key up with `has` in the dictionary that holds each integer key and the string key with the same digits. |
| `dict_export_pairs` | 文字列キーの構築済み辞書を`toPairs()`で組のリストへ変換し、ネイティブ配列から組を作るループと照合。変換だけを測る。Export the prebuilt string-keyed dictionary with `toPairs()`, compared with a loop that builds pairs from a native array; only the conversion is timed. |
| `dict_iterate_pairs` | 文字列キーの辞書の全項目を、`foreach`・`toPairs()`・`fold`のそれぞれで走査して値を合計。Sum all values of the string-keyed dictionary through `foreach`, `toPairs()` and `fold`. |
| `pipeline_full_traversal` | 全件にmap・filter・map・foldを適用。途中で打ち切らない場合の即時（Vec）と遅延（Stream）を比較。Apply map, filter, map and fold to every value, comparing eager Vec with lazy Stream when nothing stops early. |
| `vec_iterate` | `size`件の`Vec`の全値を、`foreach`で直接走査する場合と、`toList()`の配列を走査する場合で合計。Sum all `size` values of a `Vec` by iterating it directly with `foreach` and by iterating the array from `toList()`. |
| `vec_flat_map_child_lists` | 4件ずつの子リストを持つ親を`flatMap`で平坦化。変換が配列を返す場合と`Vec`を返す場合を、入れ子のネイティブループと照合。Flatten parents that each hold a child list of four with `flatMap`, for a mapper returning arrays and one returning `Vec`, compared with a nested native loop. |
| `vec_concat` | `size`件の`Vec`に、同じ値の配列または`Vec`を連結し、`array_merge`と照合。Append an array or a `Vec` of the same values to a `Vec` of `size` values, compared with `array_merge`. |
| `vec_sum_integers` | 整数`size`件を`sum()`で合計し、型を確認しない`array_sum`と照合。Sum `size` integers with `sum()`, compared with `array_sum`, which checks no types. |
| `vec_sort_by_integer_key` | `[id, キー]`の行`size`件を、比較処理を渡す`sorted`と、キーを一回ずつ計算する`sortedBy`で並べ替え。Sort `size` rows of `[id, key]` with comparator-based `sorted` and with `sortedBy`, which computes each key once. |
| `vec_group_by_integer_key` | 値を8で割った余りで分類し、グループの順序と各グループの内容を照合。Group values by remainder modulo 8, comparing group order and members. |
| `unique_integer_ids`の`vec_unique` | 既存の重複排除と同じ入力を`unique()`で処理。The existing deduplication input through `unique()`. |
| `retained_bytes` | 構築した値が保持し続けるアロケータ使用量。構築中のピークは含めない。整数キー・文字列キー・型違いの同じ数字のキーについて、ネイティブ配列と辞書を比較。Allocator bytes a built value keeps holding, excluding the construction peak, for native arrays and dictionaries with integer keys, string keys, and typed keys with the same digits. |

`fromArray`・`sortedBy`・`groupBy`・`unique`は`v0.3.0`にありません。`run.php`はこれらが無いソースで実行するとその測定だけを省略するため、残りのキーは`v0.3.0`と`v0.4.0`で比較できます。
`fromArray`, `sortedBy`, `groupBy` and `unique` do not exist in `v0.3.0`. `run.php` skips only those measurements when it runs against a source that lacks them, so the remaining keys can be compared between `v0.3.0` and `v0.4.0`.

```sh
git worktree add ../catenary-v0.3.0 v0.3.0
cp benchmarks/run.php ../catenary-v0.3.0/benchmarks/run.php
(cd ../catenary-v0.3.0 && composer install && php benchmarks/run.php --size=20000 --iterations=7)
php benchmarks/run.php --size=20000 --iterations=7
```

## v0.3.0との比較（2026-12-03の測定） / Comparison with v0.3.0 (measured 2026-12-03)

以下の`main`は測定時点のソースを表す記録上のラベルで、数値は`v0.4.0`に含まれるコレクション実装の測定結果です。将来の`main`を指すものではありません。リリースに合わせた再測定は行っておらず、元のJSON・ファイル名・表のラベルを保持しています。
The `main` label below identifies the source at measurement time; these numbers reflect the collection implementation included in `v0.4.0`, not future changes on `main`. These measurements were not rerun for the release; the original JSON, filenames and table labels are retained.

環境：PHP 8.5.13（CLI）、macOS arm64、OPcacheのCLIは無効、JITは無効、Xdebugなし、`memory_limit=128M`、`--size=20000 --iterations=7`。数値は7回の中央値（ミリ秒）で、比は`main ÷ v0.3.0`です。元のJSONは[v0.3.0](results/2026-12-03-php8.5.13-darwin-arm64-v0.3.0-size20000.json)と[main](results/2026-12-03-php8.5.13-darwin-arm64-main-size20000.json)にあります。
Environment: PHP 8.5.13 (CLI), macOS arm64, OPcache disabled for the CLI, JIT disabled, no Xdebug, `memory_limit=128M`, `--size=20000 --iterations=7`. Numbers are medians of seven runs in milliseconds; the ratio is `main ÷ v0.3.0`. The raw JSON is in [v0.3.0](results/2026-12-03-php8.5.13-darwin-arm64-v0.3.0-size20000.json) and [main](results/2026-12-03-php8.5.13-darwin-arm64-main-size20000.json).

| 測定 / Workload | v0.3.0 | main | 比 / Ratio |
| --- | ---: | ---: | ---: |
| `dict_build_integer_keys` / `dict_from_pairs` | 1.863 | 0.702 | 0.38 |
| `dict_build_integer_keys` / `dict_from_array` | — | 0.273 | — |
| `dict_build_string_keys` / `dict_from_pairs` | 1.814 | 1.359 | 0.75 |
| `dict_build_string_keys` / `dict_from_array` | — | 0.879 | — |
| `dict_build_numeric_string_keys` / `dict_from_pairs` | 1.885 | 2.656 | 1.41 |
| `dict_lookup_integer_keys` / `dict_has` | 1.373 | 0.428 | 0.31 |
| `dict_lookup_integer_keys` / `dict_get_or_default` | 1.699 | 0.678 | 0.40 |
| `dict_lookup_integer_keys` / `dict_get_option` | 2.977 | 1.850 | 0.62 |
| `dict_lookup_string_keys` / `dict_has` | 1.133 | 0.748 | 0.66 |
| `dict_lookup_string_keys` / `dict_get_or_default` | 1.470 | 1.053 | 0.72 |
| `dict_lookup_string_keys` / `dict_get_option` | 2.746 | 2.148 | 0.78 |
| `dict_lookup_string_keys_beside_integer_key` / `dict_has` | 1.131 | 0.814 | 0.72 |
| `dict_lookup_string_keys_beside_integer_key` / `dict_get_or_default` | 1.460 | 1.137 | 0.78 |
| `dict_lookup_numeric_code_keys` / `dict_has` | 1.140 | 1.403 | 1.23 |
| `dict_lookup_numeric_code_keys` / `dict_get_or_default` | 1.420 | 1.797 | 1.27 |
| `dict_lookup_typed_keys` / `dict_has` | 2.379 | 1.869 | 0.79 |
| `dict_export_native_array` / `dict_to_array` | 1.032 | 0.000 | 0.00 |
| `dict_export_pairs` / `dict_to_pairs` | 0.027 | 0.437 | 15.95 |
| `dict_iterate_pairs` / `dict_fold` | 0.787 | 0.614 | 0.78 |
| `dict_iterate_pairs` / `dict_foreach_pairs` | 0.663 | 0.932 | 1.41 |
| `dict_iterate_pairs` / `dict_to_pairs` | 0.484 | 1.470 | 3.04 |
| `dict_filter_typed_keys` / `dict_filter` | 1.697 | 1.993 | 1.17 |
| `dict_merge_typed_keys` / `dict_merge` | 1.024 | 2.145 | 2.09 |
| `dict_group_by_typed_keys` / `dict_group_by` | 4.525 | 7.104 | 1.57 |
| `dict_partition_typed_keys` / `dict_partition` | 2.184 | 3.582 | 1.64 |
| `dict_flat_map_typed_keys` / `dict_flat_map` | 11.942 | 16.637 | 1.39 |
| `dict_typed_keys_without_export` / `dict_filter` | 1.681 | 1.793 | 1.07 |
| `dict_typed_keys_without_export` / `dict_merge` | 0.870 | 0.715 | 0.82 |
| `dict_typed_keys_without_export` / `dict_group_by` | 4.397 | 5.531 | 1.26 |
| `dict_typed_keys_without_export` / `dict_partition` | 2.016 | 2.272 | 1.13 |
| `dict_typed_keys_without_export` / `dict_flat_map` | 11.007 | 12.140 | 1.10 |
| `unique_integer_ids` / `vec_unique_by` | 1.484 | 0.985 | 0.66 |
| `unique_integer_ids` / `vec_unique` | — | 0.347 | — |
| `vec_iterate` / `vec_foreach` | 0.246 | 0.260 | 1.06 |
| `vec_iterate` / `vec_to_list_foreach` | 0.065 | 0.065 | 1.01 |
| `vec_flat_map_child_lists` / `vec_flat_map_arrays` | 0.282 | 0.304 | 1.08 |
| `vec_flat_map_child_lists` / `vec_flat_map_vecs` | 0.807 | 0.417 | 0.52 |
| `vec_concat` / `vec_concat_array` | 0.111 | 0.095 | 0.86 |
| `vec_concat` / `vec_concat_vec` | 0.273 | 0.021 | 0.08 |
| `vec_sum_integers` / `vec_sum` | — | 0.118 | — |
| `pipeline_full_traversal` / `eager_vec` | 1.047 | 1.058 | 1.01 |
| `pipeline_full_traversal` / `lazy_stream` | 2.705 | 1.610 | 0.60 |
| `vec_sort_by_integer_key` / `sorted_with_comparator` | 7.731 | 7.983 | 1.03 |
| `vec_sort_by_integer_key` / `sorted_by_key` | — | 2.472 | — |
| `vec_group_by_integer_key` / `vec_group_by` | — | 0.805 | — |
| `map_then_take_10` / `lazy` | 0.085 | 0.097 | 1.15 |

| 保持バイト数 / Retained bytes | v0.3.0 | main |
| --- | ---: | ---: |
| `native_array_integer_keys` | 1,310,776 | 1,310,776 |
| `dict_integer_keys` | 6,270,832 | 1,310,888 |
| `native_array_string_keys` | 1,310,776 | 1,310,776 |
| `dict_string_keys` | 6,430,752 | 1,310,888 |
| `native_encoded_typed_keys` | 12,541,520 | 12,541,520 |
| `dict_typed_keys` | 12,541,576 | 4,572,408 |

### 読み方 / How to read these numbers

- **保持メモリと検索は減り、組の生成は増えました。** `v0.4.0`の`Dict`は値をネイティブ配列にキー自身で保持します。項目ごとに`[キー, 値]`の配列を持っていた`v0.3.0`に比べ、保持バイト数は整数キー・文字列キーでネイティブ配列とほぼ同じになり、検索と構築の時間も短くなりました。`toArray()`は、退避したキーがなければ保持している配列をそのまま返します（`dict_to_array`）。その代わり`toPairs()`は保持している組を共有できず、呼出しのたびに組を確保します。変換だけを測る`dict_export_pairs`は0.027ミリ秒から0.437ミリ秒になり、一時的なピークは約0.5MBから約4.8MBです。変換した結果を走査するところまで含めた`dict_iterate_pairs`の`dict_to_pairs`では3.04倍です。
  **Retained memory and lookups went down; building pairs went up.** A `Dict` in `v0.4.0` keeps values in a native array under their own keys. Compared with `v0.3.0`, which kept a `[key, value]` array per entry, retained bytes are nearly those of a native array for integer and string keys, and lookups and construction take less time. `toArray()` hands out the stored array itself when no key needed escaping (`dict_to_array`). In exchange, `toPairs()` can no longer share stored pairs and allocates them on every call. `dict_export_pairs`, which times only the conversion, goes from 0.027 ms to 0.437 ms, with a transient peak of about 4.8 MB instead of about 0.5 MB. Including a traversal of the converted result, `dict_to_pairs` in `dict_iterate_pairs` takes 3.04 times as long.
- **`*_typed_keys`の5測定が遅くなったのは、主に出力を`toPairs()`で変換しているためです。** これらは結果の辞書を`toPairs()`で配列にするところまでを測り、1.17〜2.09倍になりました。同じ辞書・同じ操作を変換なしで測る`dict_typed_keys_without_export`は0.82〜1.26倍です。この入力は全ての文字列キーが整数キーと同じ数字のため、文字列キー全てに退避が必要になる、`v0.4.0`の表現にとって最も不利な条件です。それでも`dict_lookup_typed_keys`が示すとおり、同じ辞書の検索は0.79倍です。
  **The five `*_typed_keys` workloads are slower mainly because they convert their output with `toPairs()`.** They measure through the conversion of the resulting dictionaries into arrays and take 1.17 to 2.09 times as long. `dict_typed_keys_without_export`, the same dictionary and operations without that conversion, takes 0.82 to 1.26 times as long. Every string key in this input has the same digits as an integer key, so every string key needs escaping: the least favorable case for the representation in `v0.4.0`. Even so, as `dict_lookup_typed_keys` shows, lookups in the same dictionary take 0.79 times as long.
- **文字列として持つ数値コードは、構築と検索が遅くなりました。** `'3'`のようなキーは全て退避が必要で、対応表への書込みが加わります（`dict_build_numeric_string_keys`は1.41倍）。先頭ゼロの有無が混在するコードの検索は、文字列が整数として読まれ得るかの判定が加わり1.23〜1.27倍です（`dict_lookup_numeric_code_keys`）。整数キーが一つ混ざるだけの通常の文字列キーは、0.72〜0.78倍のままです（`dict_lookup_string_keys_beside_integer_key`）。
  **Numeric codes kept as strings take longer to build and to look up.** Every key such as `'3'` needs escaping, which adds a write to the mapping (`dict_build_numeric_string_keys` takes 1.41 times as long). Looking up a mix of codes with and without a leading zero adds the test for whether a string could be read as an integer, and takes 1.23 to 1.27 times as long (`dict_lookup_numeric_code_keys`). Ordinary string keys beside a single integer key stay at 0.72 to 0.78 (`dict_lookup_string_keys_beside_integer_key`).
- **大きな辞書を組へ変換する回数を減らしてください。** 値だけが必要なら`values()`・`mapValues`・`fold`、ネイティブ配列で足りるなら`toArray()`、一件ずつ処理するなら`foreach`が、組のリストを保持しない方法です。
  **Convert large dictionaries into pairs less often.** `values()`, `mapValues` and `fold` when only values are needed, `toArray()` when a native array is enough, and `foreach` for one entry at a time all avoid holding a list of pairs.
- **件数の多いループでは、`Vec`を直接`foreach`するより`toList()`の配列を走査してください。** `Vec`を直接走査すると、値を一つずつイテレータ経由で受け取ります。この入力では`vec_foreach`が0.260ミリ秒、`vec_to_list_foreach`が0.065ミリ秒でした。`toList()`は配列を複製せずに返します。
  **For loops over many values, iterate the array from `toList()` rather than the `Vec` itself.** Iterating a `Vec` directly hands over each value through an iterator. On this input `vec_foreach` takes 0.260 ms and `vec_to_list_foreach` 0.065 ms. `toList()` returns the array without copying it.
- **`Vec`同士の操作は、相手のリストを直接読みます。** 子の`Vec`を返す`flatMap`は0.52倍、`Vec`を渡す`concat`は0.273ミリ秒から0.021ミリ秒になりました。配列を返す`flatMap`は、結果が`Vec`かどうかを確かめる処理が加わり1.08倍です。
  **Operations between two `Vec`s read the other list directly.** `flatMap` with a mapper returning a child `Vec` takes 0.52 times as long, and `concat` with a `Vec` goes from 0.273 ms to 0.021 ms. `flatMap` with a mapper returning arrays takes 1.08 times as long, because each result is now checked for being a `Vec`.
- **`sum`は全ての値の型を確かめてから加算します。** `vec_sum`は0.118ミリ秒、型を確かめない`array_sum`は0.022ミリ秒です。差は数値文字列やnullを黙って加算しないための確認です。
  **`sum` checks the type of every value before adding.** `vec_sum` takes 0.118 ms and `array_sum`, which checks nothing, 0.022 ms. The difference is the check that keeps numeric strings and null from being added silently.
- **`sortedBy`は比較回数ぶんのコールバックを呼ばないため、この入力では`sorted`より短時間でした。** キーの計算は`size`回で、比較はPHP内部で行います。比較処理そのものが必要な順序には`sorted`を使います。
  **`sortedBy` took less time than `sorted` on this input because it calls no callback per comparison.** It computes `size` keys and compares them inside PHP. Use `sorted` when the order needs a comparison of its own.
- **全件を走査する場合、遅延処理は即時処理より時間がかかります。** `lazy_stream`は`v0.3.0`の0.60倍になりましたが、同じ処理の`eager_vec`の約1.5倍です。Streamは、途中で打ち切る場合や全件を保持したくない場合に使います。
  **When every value is traversed, lazy evaluation still takes longer than eager evaluation.** `lazy_stream` takes 0.60 times as long as in `v0.3.0`, but about 1.5 times as long as `eager_vec` for the same work. Use a Stream to stop early or to avoid holding every value.

比は入力の大きさでも変わります。同じ環境で`--size=100000`（`memory_limit=2G`）を測定した[v0.3.0](results/2026-12-03-php8.5.13-darwin-arm64-v0.3.0-size100000.json)と[main](results/2026-12-03-php8.5.13-darwin-arm64-main-size100000.json)では、`dict_export_pairs`が0.28ミリ秒から9.19ミリ秒、`dict_partition`が2.94倍（変換なしでは1.03倍）、`dict_build_integer_keys`の`dict_from_pairs`が0.33倍、`dict_build_numeric_string_keys`が0.77倍、`dict_lookup_numeric_code_keys`の`dict_has`が1.16倍、`dict_foreach_pairs`が0.57倍、子の`Vec`を返す`flatMap`が0.33倍でした。一つの環境・入力での結果であり、他の環境や実際の処理全体の速度を示すものではありません。
Ratios also change with input size. With `--size=100000` (`memory_limit=2G`) in the same environment, [v0.3.0](results/2026-12-03-php8.5.13-darwin-arm64-v0.3.0-size100000.json) and [main](results/2026-12-03-php8.5.13-darwin-arm64-main-size100000.json) give 0.28 ms to 9.19 ms for `dict_export_pairs`, 2.94 for `dict_partition` (1.03 without the conversion), 0.33 for `dict_from_pairs` in `dict_build_integer_keys`, 0.77 for `dict_build_numeric_string_keys`, 1.16 for `dict_has` in `dict_lookup_numeric_code_keys`, 0.57 for `dict_foreach_pairs` and 0.33 for `flatMap` with a mapper returning a child `Vec`. These are results for one environment and input; they do not describe other environments or the speed of a whole application.

## 比較条件

同じPHP実行ファイル・設定・入力・マシンを使い、Xdebugを無効にして測定してください。速度を記載する場合は環境・入力・元のJSONを併記します。メモリと評価回数も確認し、微小な時間差だけでAPIの優劣を決めません。

実行テストでは、短絡位置までの呼出し回数と順序、空リストの結果、Some(null)、例外伝播、配列参照の切離しを別に検証します。ベンチマークは正しさの検証に代わるものではありません。
