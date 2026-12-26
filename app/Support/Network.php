<?php

namespace App\Support;

/** A rede de um endereço de internet, para os limites que contam por ela. */
final class Network
{
    /**
     * Os primeiros bytes do endereço, em hexadecimal: $v4 do IPv4 e $v6 do IPv6, em que a casa ou a empresa tem um /64 (8 bytes) inteiro e troca
     * de endereço à vontade dentro dele. Vazio sem um endereço válido.
     */
    public static function prefix(?string $ip, int $v4 = 4, int $v6 = 8): string
    {
        $bytes = (string) @inet_pton((string) $ip);
        // IPv4 escrito como IPv6 (::ffff:203.0.113.7): sem isto, todos eles seriam a mesma rede.
        if (strlen($bytes) === 16 && str_starts_with($bytes, str_repeat("\0", 10)."\xff\xff")) {
            $bytes = substr($bytes, 12);
        }

        return bin2hex(substr($bytes, 0, strlen($bytes) === 4 ? $v4 : $v6));
    }
}
