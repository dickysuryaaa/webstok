<?php

return [

    /*
    | Ambang stok menipis: produk dengan stok <= nilai ini dianggap menipis.
    */
    'stok_menipis' => (int) env('TOKO_STOK_MENIPIS', 5),

];
