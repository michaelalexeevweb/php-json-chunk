# Benchmarks

Seven libraries and plain `json_decode()`, over the same documents, from ten thousand records to five
million — and this library twice: handing back arrays, and handing back objects with `mapTo()`. One
machine, 2026-12-04, PHP 8.4, opcache off, version 3.0.0 (unreleased), median of 2 runs
(`json_decode()`: of 3, each in a process of its own; the block sizes: of 5), load around six, a
virtual machine running beside it. Yours will differ — what carries over is the **shape** of each line,
not the milliseconds.

**Which run.** The tables before these, taken with 2.5.0 on 2026-11-23 at a load of four to five, put
every reader 10 to 47 % faster than this run does: the same reading code over the same files, on a
busier machine this time. The order and the ratios held — this library 19 to 21 times as fast as
JsonMachine then, 18 to 21 now. The one that moved is `json_decode()`: it needs gigabytes, and slowed
most under the load — 1.52 s then and 2.24 s now for five million records — so its lead over this
library reads 1.2 to 1.5 times here, against 1.5 to 1.6 on the quieter machine. The sections on the
index, the workers and NDJSON further down are from that earlier run, and were not taken again. What
changed in the library is listed in the [changelog](CHANGELOG.md).

Reproducible from the repository:

```bash
php bin/benchmark.php --runs=2 --sizes=10000,50000,100000,500000,1000000,5000000
# json_decode() of the whole file, one process per read, and under a 512 MB limit
php bin/benchmark-json-decode.php --runs=3
# every BlockSize of this library, five runs each
php bin/benchmark.php --runs=5 --sizes=10000,50000,100000,500000,1000000,5000000 --block-sizes --parsers=PhpJsonChunk
```

Back to the [README](README.md).

## The question worth asking first

**Does the file fit in memory?** If it does, `json_decode()` is the simplest thing to use, and the
faster: this library takes 1.2 to 1.5 times as long at every size measured here, from ten thousand
records to five million — 1.5 to 1.6 on a quieter machine. Streaming is paid for in time — up to half as
long again — and in nothing else.

`json_decode()` on the whole file, same documents:

| Records | File | Time | Peak memory | Under a 512 MB limit |
|---:|---:|---:|---:|:--|
| 10k | 0.8 MB | 3.8 ms | 7.1 MB | fine |
| 50k | 3.9 MB | 19.2 ms | 35.1 MB | fine |
| 100k | 7.9 MB | 40.4 ms | 70.2 MB | fine |
| 500k | 39.9 MB | 234 ms | 349.3 MB | fine |
| 1M | 80.0 MB | 398 ms | 698.8 MB | **out of memory** |
| 5M | 404.3 MB | 2 239 ms | **3 545.9 MB** | **out of memory** |

It needs about **9× the size of the file**, every time — between 8.7× and 9.0× at every size
measured — and that ratio does not improve. Give PHP 4 GB and it reads the 404 MB document in two and a
quarter seconds. Give it the 512 MB that many deployments run with, and it stops at a file of roughly
58 MB.

`PhpJsonChunk` reads that same 404 MB document at **0.16 MB**, in 2.70 s.

## Memory: flat against climbing

```mermaid
xychart-beta
    title "Peak memory (MB): json_decode against streaming"
    x-axis "records" [10k, 50k, 100k, 500k, 1M, 5M]
    y-axis "peak MB" 0 --> 3600
    line "json_decode()" [7.1, 35.1, 70.2, 349.3, 698.8, 3545.9]
    line "PhpJsonChunk" [0.16, 0.16, 0.16, 0.16, 0.16, 0.16]
```

The flat line along the bottom is the whole product. It is 0.16 MB at ten thousand records and
0.16 MB at five million, because memory follows the biggest single element — and the 4 KB run of
elements decoded at once — never the length of the file. Every streaming reader in this comparison has
a flat line here; they differ only in how low it sits — from 0.01 MB to 0.31 MB — and all of them are
invisible against `json_decode()`. Objects do not change that: with `mapTo()` this library stays at
0.16 MB, each object living as long as its item does.

## Time: every line is straight, the slope is what differs

```mermaid
xychart-beta
    title "Time (seconds) by record count"
    x-axis "records" [10k, 50k, 100k, 500k, 1M, 5M]
    y-axis "seconds" 0 --> 430
    line "json_decode()" [0.004, 0.02, 0.04, 0.23, 0.40, 2.24]
    line "PhpJsonChunk" [0.005, 0.03, 0.06, 0.28, 0.53, 2.70]
    line "PhpJsonChunk mapTo()" [0.011, 0.05, 0.11, 0.55, 1.09, 5.47]
    line "Symfony json-streamer" [0.05, 0.25, 0.50, 2.59, 5.16, 25.56]
    line "JsonMachine" [0.11, 0.55, 1.08, 5.50, 10.87, 54.35]
    line "crocodile2u" [0.13, 0.64, 1.28, 6.46, 13.17, 65.48]
    line "Salsify" [0.34, 1.72, 3.42, 17.76, 34.81, 175.80]
    line "JsonCollectionParser" [0.35, 1.77, 3.52, 18.09, 39.23, 180.20]
    line "JsonDecodeStream" [0.83, 4.13, 8.29, 43.26, 84.84, 420.69]
```

Nothing here degrades as the file grows — every line is straight, so a document ten times bigger takes
ten times longer and no worse. What separates them is the constant, and the spread is wide: at five
million records the range is 2.7 s to 421 s. `PhpJsonChunk` and `json_decode()` lie on top of each other
along the bottom, `mapTo()` just above them.

`PhpJsonChunk` reads **about half a millisecond per thousand records** at every size measured:

| Records | 10k | 50k | 100k | 500k | 1M | 5M |
|---|---:|---:|---:|---:|---:|---:|
| ms per 1 000 records | 0.54 | 0.58 | 0.60 | 0.57 | 0.53 | 0.54 |

## The numbers

**Every number is one complete read**: open the file, walk every record to the end, hand each one back
as a PHP value. Not a chunk, not a sample, and no `chunkSize` — the loop is item by item. So the
5 000 000 row is five million records read, and 2 704 ms over five million records is **0.54 µs
per record**.

Time in milliseconds, with the wall-clock reading beneath it once milliseconds stop being legible.
`json_decode()` is in the table because it is what everyone actually compares against — it is not a
streaming reader, and its column is there to be beaten on memory.

| Records | `json_decode()` | PhpJsonChunk | PhpJsonChunk `mapTo()`² | Symfony json-streamer² | JsonMachine | crocodile2u | Salsify¹ | JsonCollectionParser | JsonDecodeStream |
|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| 10k | *3.8* | **5.4** | 10.8 | 50.8 | 111.9 | 128.3 | 340.7 | 347.9 | 829.5 |
| 50k | *19.2* | **29.1** | 54.5 | 251.7 | 548.6 | 644.1 | 1 723.6 | 1 765.9 | 4 129.3 |
| 100k | *40.4* | **59.6** | 108.8 | 504.4 | 1 083.9 | 1 280.5 | 3 420.6 | 3 520.2 | 8 290.7 |
| 500k | *234.0* | **284.6** | 545.3 | 2 592.2 | 5 500.7 | 6 457.7 | 17 759.8<br><sub>18 s</sub> | 18 086.4<br><sub>18 s</sub> | 43 255.3<br><sub>43 s</sub> |
| 1M | *397.7* | **531.8** | 1 091.2 | 5 156.8 | 10 865.6<br><sub>11 s</sub> | 13 174.5<br><sub>13 s</sub> | 34 811.9<br><sub>35 s</sub> | 39 233.1<br><sub>39 s</sub> | 84 837.2<br><sub>1m 25s</sub> |
| 5M | *2 239.4*<br><sub>2.2 s</sub> | **2 704.0**<br><sub>**2.7 s**</sub> | 5 466.7<br><sub>5.5 s</sub> | 25 556.8<br><sub>26 s</sub> | 54 353.6<br><sub>54 s</sub> | 65 483.8<br><sub>1m 5s</sub> | 175 802.0<br><sub>2m 56s</sub> | 180 198.3<br><sub>3m 0s</sub> | 420 687.4<br><sub>7m 1s</sub> |
| **peak MB** | **7.1 → 3 546** | 0.16 | 0.16 | 0.19–0.26 | 0.31 | **0.01** | 0.03–0.04 | 0.03–0.04 | 0.04 |

Five million records is where the spread stops being an abstraction: under three seconds against seven
minutes, over the same 404 MB file.

**Read the last row across, not down.** Every streaming reader holds the same memory at ten thousand
records as at five million — a few of them wander by a hundredth of a megabyte between sizes, which is
rounding, not growth. `json_decode()` has an arrow instead of a number, because its memory *is* the
file: close to 9× of it, every time. That is the only difference in this table that changes what is
possible, rather than what is quick.

`json_decode()` is faster than this library at every size — 1.2 to 1.5 times in this run. It stops
running at a file of roughly 58 MB under a 512 MB limit, and that is the whole reason the rest of this
table exists.

Among the streaming readers, `PhpJsonChunk` is the fastest at every size — **18 to 21 times** quicker
than JsonMachine, the next one along that hands back arrays: 21× at ten thousand records, 18× at a
hundred thousand, 20× at five million.

**Objects, like for like.** Symfony's json-streamer hands back an object of a class for each item, not
an array, so it is compared with this library's `mapTo()` building the same class: `mapTo()` is **4.6 to
4.8 times** as fast at every size, and builds its objects in about twice the time it takes to read the
arrays — 1.8 to 2.1 times.

It is **not** the thinnest: `crocodile2u` holds a sixteenth of the memory and three others hold about a
quarter of it. What 0.16 MB buys is a decoded PHP value per item and a key path to reach it; a parser
that hands you events rather than values has less to keep.

<sub>¹ `salsify` is a SAX parser and is not doing the same work: the listener in the benchmark counts
elements without ever building one, so its time is a floor rather than a like-for-like measurement.
Every other column hands back a PHP value for each element, and the benchmark iterates all of them.</sub>

<sub>² These two hand back an object per record — the same `BenchmarkRecord` class of four typed
properties — rather than an array: Symfony by setting its properties, `mapTo()` through its
constructor. Symfony is read as an iterable, so that it streams; read as a list it gathers every object
before handing back the first.</sub>

## Every reader and every block size

The same documents again, with this library at each of its [block sizes](docs/reading.md#block-size-memory-against-speed)
— time in milliseconds. Its rows come from their own run, five rounds each; the default read 100 000
records in 54.1 ms there and in 59.6 ms in the run above, so the rows sit together fairly.

| Reader | 10k | 50k | 100k | 500k | 1M | 5M | peak MB |
|---|---:|---:|---:|---:|---:|---:|---:|
| `json_decode()` | *3.8* | *19.2* | *40.4* | *234.0* | *397.7* | *2 239* | 7.1 → 3 546 |
| **PhpJsonChunk `Auto`** (default) | 5.4 | 27.0 | 54.1 | 268.5 | 534.0 | 2 671 | 0.16 |
| PhpJsonChunk `Kb8` | 6.7 | 32.1 | 62.7 | 319.0 | 644.6 | 3 152 | **0.11** |
| PhpJsonChunk `Kb16` | 5.9 | 29.9 | 59.0 | 288.7 | 579.1 | 2 885 | 0.11 |
| PhpJsonChunk `Kb32` | 5.7 | 28.1 | 56.4 | 278.1 | 542.5 | 2 772 | 0.13 |
| PhpJsonChunk `Kb64` | 5.5 | 27.5 | 54.4 | 266.4 | 533.9 | 2 700 | 0.16 |
| PhpJsonChunk `Kb128` | 5.3 | 28.3 | 52.8 | 260.8 | 532.1 | 2 644 | 0.27–0.29 |
| PhpJsonChunk `Kb256` | 5.3 | 26.2 | 53.8 | 261.5 | 523.5 | 2 646 | 0.52–0.55 |
| PhpJsonChunk `Kb512` | 5.5 | 27.0 | 53.2 | 262.0 | 522.2 | 2 617 | 1.02–1.04 |
| PhpJsonChunk `Mb1` | 5.3 | 28.2 | 52.2 | 263.7 | 521.0 | 2 619 | 1.10–2.05 |
| PhpJsonChunk `mapTo()`² | 10.8 | 55.3 | 109.5 | 547.4 | 1 087 | 5 453 | 0.16 |
| Symfony json-streamer² | 50.8 | 251.7 | 504.4 | 2 592 | 5 157 | 25 557 | 0.19–0.26 |
| JsonMachine | 111.9 | 548.6 | 1 084 | 5 501 | 10 866 | 54 354 | 0.31 |
| crocodile2u | 128.3 | 644.1 | 1 281 | 6 458 | 13 175 | 65 484 | 0.01 |
| Salsify¹ | 340.7 | 1 724 | 3 421 | 17 760 | 34 812 | 175 802 | 0.03–0.04 |
| JsonCollectionParser | 347.9 | 1 766 | 3 520 | 18 086 | 39 233 | 180 198 | 0.03–0.04 |
| JsonDecodeStream | 829.5 | 4 129 | 8 291 | 43 255 | 84 837 | 420 687 | 0.04 |

On records this small the block hardly moves the time — `Kb8` is 15 to 20 % behind, and everything
from 32 KB up is within a few percent — while memory goes from 0.11 MB to 2 MB. `Auto` stays at 64 KB on
such records and reads like `Kb64`. Where the block decides the time is large elements;
[measured there](docs/reading.md#block-size-memory-against-speed) with `php bin/benchmark-blocks.php`.

## An index, and workers side by side

Reproducible with:

```bash
php bin/benchmark-index.php --workers=1,2,4,6,8,12,16
```

The same five million records, measured with 2.5.0 on a quiet machine (2026-11-23, load around five,
twelve cores: six performance, six efficiency):

| | time |
|---|---:|
| building the index — 4 929 checkpoints, saved as 94 KB | 2.16 s |
| `getNth(4_999_999)`, no index | 2.34 s |
| `readFrom($index, 4_999_999, 1)` | 0.0002 s |

One pass with every record encoded and hashed — light work, as any real handler's is at the least —
through `forEachInParallel()`, a call per record, and `readInParallel()`, a call per part:

| workers | `forEachInParallel()` | | `readInParallel()` | |
|---:|---:|---:|---:|---:|
| none (a plain read) | 4.09 s | | 4.09 s | |
| 1 | 4.91 s | 0.8× | 4.63 s | 0.9× |
| 2 | 2.53 s | 1.6× | 2.37 s | 1.7× |
| 4 | 1.28 s | 3.2× | 1.21 s | 3.4× |
| 6 | 0.87 s | 4.7× | 0.82 s | 5.0× |
| 8 | 0.74 s | 5.5× | 0.70 s | 5.9× |
| 12 | 0.61 s | 6.7× | 0.57 s | 7.1× |
| 16 | 0.60 s | 6.8× | 0.57 s | 7.1× |

It grows with the workers up to the cores and stops there. One worker is slower than a plain loop — a
fork, and with `forEachInParallel()` a call per record. A handler that waits on a database or the
network gains from more workers than cores; this one does not wait. The plain read is faster than it
was in 2.3.0 — 4.54 s then — since 2.4.0 hands values on without a generator in between, so the
multiples here are a little smaller and the times a little better.

### The same records as NDJSON

`indexValues()`, in the same run: the five million records one to a line, 404 MB.

| | time |
|---|---:|
| building the index — 5 000 checkpoints | 2.32 s |
| `readValues($path, 1, 4_999_999)`, no index | 2.43 s |
| `readFrom($index, 4_999_999, 1)` | 0.0006 s |

| workers, `readInParallel()` | time | against a plain read |
|---:|---:|---:|
| none (a plain `readValues()`) | 4.19 s | |
| 1 | 4.51 s | 0.9× |
| 2 | 2.32 s | 1.8× |
| 4 | 1.17 s | 3.6× |
| 6 | 0.79 s | 5.3× |
| 8 | 0.67 s | 6.2× |
| 12 | 0.54 s | 7.8× |
| 16 | 0.55 s | 7.6× |

A checkpoint every 1 000 lines exactly: since 2.2.0 the checkpoints due inside a batch of lines are
found in it, where before they fell only where a batch started.

### Building an NDJSON index with workers

`indexValues($path, workers: N)`, the same five million lines (404 MB), best of two, 2.5.0, load
around five:

| workers | building the index | against one process |
|---:|---:|---:|
| 1 | 2.32 s | |
| 2 | 1.37 s | 1.7× |
| 4 | 0.70 s | 3.3× |
| 6 | 0.48 s | 4.8× |
| 8 | 0.40 s | 5.8× |
| 12 | 0.34 s | 6.8× |

### `readValues()`: one to a line, and pretty-printed

```bash
php bin/benchmark-values.php
```

| 200 000 documents (16 MB one to a line) | 2.0.0 | 2.1.0 | 2.5.0 |
|---|---:|---:|---:|
| one per line, `fgets()` + `json_decode()` | 88 ms | 84 ms | 85 ms |
| one per line, `readValues()` | 182 ms | 100 ms | 91 ms |
| pretty-printed one after another, `readValues()` | 205 ms | 180 ms | 184 ms |

2.0.0 measured from a copy of its source in the same session, load around fourteen; 2.1.0 and 2.5.0 on a
quiet machine. Within one run 2.0.0 and 2.1.0 stood at 182 and 104 ms. 2.3.1 took the lines of a block
straight on to the reader, without gathering them first, and a line cut by the end of a block the fast
way too: what is left between `readValues()` and the plain loop is the generator.

A run with the machine busy — a virtual machine taking two cores — gave 5.2× at six workers and *less* at
twelve than at eight: the workers had no cores to run on. Measure on a quiet machine.

## Method

- Dataset: synthetic root-array JSON, identical for every parser, four fields per record:
  `{"id":1,"name":"test","surname":"test","createdAt":"2023-01-01T00:00:00.000Z"}`.
- Metric: wall-clock time around the **whole** read — constructing the reader, opening the file, and
  iterating every record to the end — plus the peak memory delta over that span. Nothing is amortised
  and nothing is sampled.
- No chunking: every parser is asked for one item at a time, which is the shape they all share.
- Each size is generated once and read by every parser in turn; run order is shuffled between runs.
- `json_decode()` is measured separately, one process per read, by `bin/benchmark-json-decode.php`, so
  a run that exhausts memory does not take the others with it; a second pass under a 512 MB limit gives
  the 512 MB column.

### What each parser is asked to do

Five of them hand back an array — or a `stdClass` — for every element, and the benchmark iterates all
of them: `PhpJsonChunk`, `JsonMachine`, `JsonDecodeStream`, `JsonCollectionParser` and
`crocodile2u/json-streamer`.

Two hand back an object of a class: `symfony/json-streamer` and `PhpJsonChunk` with `mapTo()`, both
building the same four-property `BenchmarkRecord`, and the benchmark reads a property of each, so that
Symfony's lazy objects are built rather than left as ghosts. Symfony needs PHP 8.2 or later and is left
out where it is not installed.

**`salsify/json-streaming-parser` is not doing the same work.** It is a SAX-style parser: it reports
events, and the benchmark's listener counts root-array elements without ever assembling one. Its
number is a floor — materialising the items would only add to it.

One difference that turned out not to matter: `JsonMachine` yields `stdClass` by default where the
others yield arrays. Re-measured with `ExtJsonDecoder(true)` so that it yields arrays too, 100k
records took 1 078 ms against 1 053 ms with objects — a 2% difference, which is noise at this scale
and not where the gap comes from.

## Compared against

- [`PhpJsonChunk`](https://github.com/michaelalexeevweb/php-json-chunk)
- [`JsonMachine`](https://github.com/halaxa/json-machine)
- [`crocodile2u/json-streamer`](https://packagist.org/packages/crocodile2u/json-streamer)
- [`symfony/json-streamer`](https://packagist.org/packages/symfony/json-streamer)
- [`salsify/json-streaming-parser`](https://github.com/salsify/jsonstreamingparser)
- [`MAXakaWIZARD/JsonCollectionParser`](https://github.com/MAXakaWIZARD/JsonCollectionParser)
- [`klkvsk/json-decode-stream`](https://github.com/klkvsk/json-decode-stream)
