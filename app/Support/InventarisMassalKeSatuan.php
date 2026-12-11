<?php

namespace App\Support;

use RuntimeException;

/**
 * Pencatatan massal berjumlah lebih dari 1 hendak diubah menjadi
 * satuan (invarian kontrak §8 nomor 6). Panel menampilkannya
 * sebagai galat validasi kolom pencatatan (422), API sebagai
 * konflik 409; pesannya satu sumber dari InventarisService.
 */
class InventarisMassalKeSatuan extends RuntimeException {}
