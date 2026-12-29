<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Services\WalletAddress;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class WalletAddressTest extends TestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function addressesWithChecksum(): iterable
    {
        yield 'bitcoin P2PKH' => ['bitcoin', '1A1zP1eP5QGefi2DMPTfTL5SLmv7DivfNa'];
        yield 'bitcoin P2SH' => ['bitcoin', '3J98t1WpEZ73CNmQviecrnyiWrnqRhWNLy'];
        yield 'bitcoin SegWit' => ['bitcoin', 'bc1qw508d6qejxtdg4y5r3zarvary0c5xw7kv8f3t4'];
        yield 'bitcoin Taproot' => ['bitcoin', 'bc1p0xlxvlhemja6c4dqv22uapctqupfhlxm9h8z3k2e72q4k9hcz7vqzk5jj0'];
        yield 'ethereum' => ['ethereum', '0x5aAeb6053F3E94C9b9A09f33669435E7Ef1BeAed'];
        yield 'polygon' => ['polygon', '0xfB6916095ca1df60bB79Ce92cE3Ea74c37c5d359'];
        yield 'dogecoin' => ['dogecoin', 'DH5yaieqoZN36fDVciNyRueRGvGLR3mr7L'];
        yield 'tron' => ['tron', 'TR7NHqjeKQxGTCi8q8ZY4pL8otSzgjLj6t'];
        yield 'xrp' => ['xrp', 'rHb9CJAWyB4rj91VRWn96DkukG4bwdtyTh'];
        yield 'xrp X-address' => ['xrp', 'X7AcgcsBL6XDcUb289X4mJ8djcdyKaB5hJDWMArnXr61cqZ'];
        yield 'monero' => ['monero', '44AFFq5kSiGBoZ4NMDwYtN18obc8AemS33DBLWs3H7otXft3XjrpDtQGv7SqSsaBYBb98uNbr2VBBEt7f2wfn3RVGQBEP3A'];
        yield 'monero subaddress' => ['monero', '888tNkZrPN6JsEgekjMnABU4TBzc2Dt29EPAvkRxbANsAnjyPbb3iQ1YBRk1UXcdRsiKc9dhwMVgN5S9cQUiyoogDavup3H'];
        yield 'xlm' => ['xlm', 'GA7QYNF7SOWQ3GLR2BGMZEHXAVIRZA4KVWLTJJFC7MGXUA74P7UJVSGZ'];
        yield 'xlm muxed' => ['xlm', 'MA7QYNF7SOWQ3GLR2BGMZEHXAVIRZA4KVWLTJJFC7MGXUA74P7UJUAAAAAAAAAAAACJUQ'];
        yield 'cardano base' => ['cardano', 'addr1qx2fxv2umyhttkxyxp8x0dlpdt3k6cwng5pxj3jhsydzer3n0d3vllmyqwsx5wktcd8cc3sq835lu7drv2xwl2wywfgse35a3x'];
        yield 'cardano pointer' => ['cardano', 'addr1gx2fxv2umyhttkxyxp8x0dlpdt3k6cwng5pxj3jhsydzer5pnz75xxcrzqf96k'];
        yield 'cardano enterprise' => ['cardano', 'addr1vx2fxv2umyhttkxyxp8x0dlpdt3k6cwng5pxj3jhsydzers66hrl8'];
        yield 'cardano Byron' => ['cardano', '37btjrVyb4KDXBNC4haBVPCrro8AQPHwvCMp3RFhhSVWwfFmZ6wwzSK6JK1hY6wHNmtrpTf1kdbva8TCneM2YsiXT7mrzT21EacHnPpz5YyUdj64na'];
        yield 'polkadot' => ['polkadot', '15oF4uVJwmo4TdGW7VfQxNLavjCXviqxT9S1MgbjMNHr6Sp5'];
        yield 'polkadot generic' => ['polkadot', '5GrwvaEF5zXb26Fz9rcQpDWS57CtERHpNehXCPcNoHGKutQY'];
        yield 'litecoin P2PKH' => ['litecoin', 'LhDDDLZffBpL9NA6TrjiHqCJtBcVNKCzGH'];
        yield 'litecoin P2SH' => ['litecoin', 'MVtRBZAF5Yk5nESGWhQMG5jt9C8NnLEgPT'];
        yield 'litecoin SegWit' => ['litecoin', 'ltc1q7yhdfnnp927wdansrl25wy3jrnw5peyz6psmha'];
        yield 'litecoin MWEB' => ['litecoin', 'ltcmweb1qqtcja4xwvy4teehkwq0a23cjxgwd6s8ys2lkt5j0cl4zzj8qfdpf6ql39m2vucf2hnn0vuql64r3yvsum4qwfq4lvhfyl3l2y9ywqj6zn5ccfl4r'];
    }

    #[DataProvider('addressesWithChecksum')]
    public function test_an_address_is_valid_until_one_character_is_wrong(string $platform, string $address): void
    {
        $this->assertTrue(WalletAddress::isValid($platform, $address));

        foreach (range(0, \strlen($address) - 1) as $index) {
            $this->assertFalse(WalletAddress::isValid($platform, substr($address, 0, $index).substr($address, $index + 1)), "Without character {$index}");
            foreach (['2', 'q', 'Q', 'z', '0'] as $character) {
                // The checksum of Ethereum is the case of the letters, a digit in place of another one is not always noticed.
                if ($address[$index] !== $character && ! str_starts_with($address, '0x')) {
                    $this->assertFalse(WalletAddress::isValid($platform, substr_replace($address, $character, $index, 1)), "{$character} at {$index}");
                }
            }
            $otherCase = ctype_lower($address[$index]) ? strtoupper($address[$index]) : strtolower($address[$index]);
            if ($otherCase !== $address[$index]) {
                $this->assertFalse(WalletAddress::isValid($platform, substr_replace($address, $otherCase, $index, 1)), "Other case at {$index}");
            }
        }
    }

    public function test_forms_without_a_checksum_are_checked_by_length_and_characters(): void
    {
        $this->assertTrue(WalletAddress::isValid('solana', 'TokenkegQfeZyiNwAJbNbGKPFXCWuBvf9Ss623VQ5DA'));
        $this->assertTrue(WalletAddress::isValid('solana', '11111111111111111111111111111111'));
        $this->assertFalse(WalletAddress::isValid('solana', 'TokenkegQfeZyiNwAJbNbGKPFXCWuBvf9Ss623VQ5D'));
        $this->assertFalse(WalletAddress::isValid('solana', 'TokenkegQfeZyiNwAJbNbGKPFXCWuBvf9Ss623VQ5D0'));
        $this->assertTrue(WalletAddress::isValid('ethereum', '0x5aaeb6053f3e94c9b9a09f33669435e7ef1beaed'));
        $this->assertFalse(WalletAddress::isValid('ethereum', '0x5aaeb6053f3e94c9b9a09f33669435e7ef1beae'));
    }

    public function test_an_uppercase_segwit_address_is_valid(): void
    {
        $this->assertTrue(WalletAddress::isValid('bitcoin', 'BC1QW508D6QEJXTDG4Y5R3ZARVARY0C5XW7KV8F3T4'));
    }

    /** @return iterable<string, array{string, string}> */
    public static function wrongValues(): iterable
    {
        yield 'text' => ['bitcoin', 'no address'];
        yield 'payment link' => ['bitcoin', 'bitcoin:bc1qw508d6qejxtdg4y5r3zarvary0c5xw7kv8f3t4'];
        yield 'bitcoin testnet' => ['bitcoin', 'tb1qw508d6qejxtdg4y5r3zarvary0c5xw7kxpjzsx'];
        yield 'SegWit version 1 with the old checksum' => ['bitcoin', 'bc1p0xlxvlhemja6c4dqv22uapctqupfhlxm9h8z3k2e72q4k9hcz7vqh2y7hd'];
        yield 'half a litecoin MWEB address' => ['litecoin', 'ltcmweb1qqqqsyqcyq5rqwzqfpg9scrgwpugpzysnzs23v9ccrydpk8qarc0jqs3uv7g'];
        yield 'dogecoin address for bitcoin' => ['bitcoin', 'DH5yaieqoZN36fDVciNyRueRGvGLR3mr7L'];
        yield 'bitcoin address for ethereum' => ['ethereum', '1A1zP1eP5QGefi2DMPTfTL5SLmv7DivfNa'];
        yield 'cardano testnet' => ['cardano', 'addr1vpu5vlrf4xkxv2qpwngf6cjhtw542ayty80v8dyr49rf5eg0yu80w'];
        yield 'too long' => ['solana', str_repeat('1', 2048)];
        yield 'empty' => ['monero', ''];
        yield 'unknown platform' => ['kofi', '1A1zP1eP5QGefi2DMPTfTL5SLmv7DivfNa'];
    }

    #[DataProvider('wrongValues')]
    public function test_other_values_are_refused(string $platform, string $value): void
    {
        $this->assertFalse(WalletAddress::isValid($platform, $value));
    }
}
