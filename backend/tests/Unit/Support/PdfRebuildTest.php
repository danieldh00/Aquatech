<?php

namespace Tests\Unit\Support;

use App\Domains\Webshop\Orders\OrderSlips;
use App\Support\Pdf\PdfAscii;
use App\Support\Pdf\PdfRebuild;
use PHPUnit\Framework\TestCase;

/**
 * The rebuild of an uploaded PDF (Melding: TAK-0181): the same verdicts and messages as the old storefront's
 * inspectSlip (pdf-lib), a clean file that the slip screen accepts, and refusals of what cannot be bounded.
 */
final class PdfRebuildTest extends TestCase
{
    /** Two pages made by pdf-lib with compressed object streams, a link annotation, a page action and an open action (JavaScript). */
    private const string PDF_LIB_ACTIVE = 'JVBERi0xLjcKJYGBgYEKCjYgMCBvYmoKPDwKL0ZpbHRlciAvRmxhdGVEZWNvZGUKL0xlbmd0aCAxMDcKPj4Kc3RyZWFtCnicHYqxCsJAEAX79xVbC5K3Z7J7B5IicGJhI+wPiERRtFBCvl9OBgYG5oMpQGl87+iO82udl8f1snWW3Gd6LpJ6iRuaT9D/qjJQnJR4Yz/Q1CZLdrCa6K3cilXTxJ2OEk/EBjVwxg91SxgeCmVuZHN0cmVhbQplbmRvYmoKCjggMCBvYmoKPDwKL0ZpbHRlciAvRmxhdGVEZWNvZGUKL0xlbmd0aCAxMDcKPj4Kc3RyZWFtCnicHYqxCoNAEAX79xVbB0L2Vu+dQkghnFikCewPiKgkxMIQ8v1yYWBgYHZ0DpXCZ8VlmN+/+fucxnObamNjkY1YLb6g+I7wX4NElaQqvuEalYEdjT2zaSqV2DIzmFZ2E3/BT8iOBw50ghgcCmVuZHN0cmVhbQplbmRvYmoKCjEwIDAgb2JqCjw8Ci9GaWx0ZXIgL0ZsYXRlRGVjb2RlCi9UeXBlIC9PYmpTdG0KL04gNwovRmlyc3QgNDAKL0xlbmd0aCA0OTUKPj4Kc3RyZWFtCnic1VNLj9MwEL77V8yxPbB+NHGcVVUp2wew7KqrFgQCcfCmVgkUO0rcVfn3zCTt7vaAkIALisaOZ755fPaMBAEKUgEjkLgmoEUCKWijIYN8ZCAHKWUG4zHjb3/UDvid3bqW8TfVpoVPCBWwQiitnxmfhr2PoNhkwp48pjbaXdiy3hUkgRlf1s4XZayCfxa8VzC+Bn5tH+y6bKo6Mn69hoGt6wu7c00cyOGQEhxz3DVhsy9dA+PFfLEQIhNC6ARFC6FmuE9RchSFZ7Qpg/8oWXIU1GUjIUYF2ha96Kz3IXuHTY/+c9wRqwkz67GJ6c+PeSnXvI+hfldPPmH8NmxmNjoYzC6VUFoqmUktzSj9OMQLbZyN4f8l19WPT/pLhmedsggeX3u9v4/dkZSS8SvbOrIAf+V2Dy5WpWV87suwqfwW+PvKF76tTorziNRy1HiNQ/9j561cG/ZNia1IuC4y/TwGf5GJ3CDzzOQ4EOSCIfmH5f1XV3ZQOs4P8eU6EqteQbpbt6nsVTjgXAj80jwFkyiai8L7EGle8qdJ8RFrIp0+6YqiK2T55wPx99zzLFHaqFSbf879nLU5sj4rucM+64Cbyn+jojF3H1eKXihuVzlezLvVa0YLDL7EWLeXnLuHanfhDvZ7vXOnq/kJr5g8bwplbmRzdHJlYW0KZW5kb2JqCgoxMSAwIG9iago8PAovU2l6ZSAxMgovUm9vdCAyIDAgUgovSW5mbyAzIDAgUgovRmlsdGVyIC9GbGF0ZURlY29kZQovVHlwZSAvWFJlZgovTGVuZ3RoIDQ5Ci9XIFsgMSAyIDIgXQovSW5kZXggWyAwIDEyIF0KPj4Kc3RyZWFtCnicJcmxDQAgDMRAfwIUVIzLgNSsFPSiOVkyUBVMMDJh0jSx/uji/BrSBuWFB5TGBIoKZW5kc3RyZWFtCmVuZG9iagoKc3RhcnR4cmVmCjk3NAolJUVPRg==';

    /**
     * A plain PDF with this many pages and a page size.
     */
    private static function pdf(int $pages = 1, string $box = '0 0 595 842', string $extra = '', string $trailer = ''): string
    {
        $kids = implode(' ', array_map(static fn (int $index): string => (3 + $index).' 0 R', range(0, $pages - 1)));
        $body = "%PDF-1.4\n1 0 obj << /Type /Catalog /Pages 2 0 R >> endobj\n2 0 obj << /Type /Pages /Kids [{$kids}] /Count {$pages} /MediaBox [{$box}] >> endobj\n";
        for ($index = 0; $index < $pages; $index++) {
            $body .= (3 + $index)." 0 obj << /Type /Page /Parent 2 0 R {$extra} >> endobj\n";
        }

        return $body."trailer << /Root 1 0 R {$trailer} >>\n%%EOF\n";
    }

    /**
     * @return array{bytes?: string, pages?: int, error?: string}
     */
    private static function check(string $bytes): array
    {
        return PdfRebuild::check($bytes, 2 * 1024 * 1024, 10, 'De pakbon');
    }

    public function test_a_pdf_lib_file_with_object_streams_is_rebuilt_without_its_actions(): void
    {
        $source = (string) base64_decode(self::PDF_LIB_ACTIVE, true);
        $this->assertStringNotContainsString('/Annots', $source, 'the page tree sits in a compressed object stream');
        $result = self::check($source);
        $this->assertSame(2, $result['pages'] ?? null);
        $clean = $result['bytes'] ?? '';
        $this->assertNull(OrderSlips::problem($clean));
        $this->assertSame(2, OrderSlips::pages($clean));
        foreach (['/Annots', '/AA', '/OpenAction', '/JavaScript', '/URI', '/ObjStm'] as $gone) {
            $this->assertStringNotContainsString($gone, $clean);
        }
        // The rebuilt file can be rebuilt again: it is a valid PDF.
        $this->assertSame(2, self::check($clean)['pages'] ?? null);
    }

    public function test_the_storefronts_refusals_and_messages(): void
    {
        $this->assertSame(['error' => 'Het bestand is leeg.'], self::check('%PDF-1.4'));
        $this->assertSame(['error' => 'Dit is geen PDF-bestand.'], self::check(str_repeat('x', 100)));
        $this->assertSame(['error' => 'De pakbon is te groot (hoogstens 2 MB).'], self::check('%PDF-'.str_repeat('x', 2 * 1024 * 1024)));
        $this->assertSame(['error' => "De pakbon heeft te veel pagina's (hoogstens 10)."], self::check(self::pdf(11)));
        $this->assertSame(['error' => 'De paginagrootte van de PDF is niet bruikbaar.'], self::check(self::pdf(1, '0 0 50 50')));
        $this->assertSame(['error' => 'Deze PDF kan niet worden verwerkt.'], self::check(str_replace(' /MediaBox [0 0 595 842]', '', self::pdf())));
        $this->assertSame(['error' => PdfRebuild::UNREADABLE], self::check(self::pdf(trailer: '/Encrypt 9 0 R')));
        $this->assertSame(['error' => PdfRebuild::UNREADABLE], self::check("%PDF-1.4\n".str_repeat('rommel ', 20)."\n%%EOF\n"));
        $this->assertSame(['error' => PdfRebuild::NO_PAGES], self::check(str_replace(['[3 0 R]', '/Count 1'], ['[]', '/Count 0'], self::pdf())));
        $this->assertSame(1, self::check(self::pdf())['pages'] ?? null);
    }

    public function test_filters_that_cannot_be_bounded_are_refused(): void
    {
        $this->assertSame(['error' => PdfRebuild::UNSUPPORTED], self::check(self::pdf(extra: '/X << /Filter /RunLen#67thDecode >>')));
        $this->assertSame(['error' => PdfRebuild::UNSUPPORTED], self::check(self::pdf(extra: '/X << /Filter [/FlateDecode /LZWDecode] >>')));
        // A filter by reference could point into a compressed object stream.
        $this->assertSame(['error' => PdfRebuild::UNSUPPORTED], self::check(self::pdf(extra: '/X << /Filter 9 0 R >>')));
        $this->assertArrayHasKey('bytes', self::check(self::pdf(extra: '/X << /Filter [ /FlateDecode % tekst
 /DCTDecode ] >>')));
    }

    /** One page whose contents are this stream. */
    private static function withContents(string $data, string $dictionary): string
    {
        $length = strlen($data);

        return str_replace('trailer', "9 0 obj << /Length {$length} {$dictionary} >>\nstream\n{$data}\nendstream\nendobj\ntrailer", self::pdf(extra: '/Contents 9 0 R'));
    }

    /** ASCII85 as a PDF writes it, with line breaks and `z`. */
    private static function ascii85(string $bytes): string
    {
        $out = '';
        foreach (str_split($bytes, 4) as $group) {
            $missing = 4 - strlen($group);
            $value = hexdec(bin2hex(str_pad($group, 4, "\0")));
            $text = '';
            for ($index = 0; $index < 5; $index++) {
                $text = chr(((int) ($value % 85) + 33) & 255).$text;
                $value = intdiv((int) $value, 85);
            }
            $out .= $text === '!!!!!' && $missing === 0 ? 'z' : substr($text, 0, 5 - $missing);
        }

        return chunk_split($out, 72, "\n").'~>';
    }

    public function test_a_text_encoding_is_taken_off_and_the_content_stays_the_same(): void
    {
        $drawing = "0 0 m 100 100 l S \0\0\0\0\0\0\0\0 einde";
        $packed = (string) gzcompress($drawing);
        // The example of the PDF specification, and every length of the last group.
        $this->assertSame('Man ', PdfAscii::decode('ASCII85Decode', "9jqo\n^~>", 100));
        foreach ([$drawing, $drawing.'a', $drawing.'ab', $drawing.'abc'] as $bytes) {
            $this->assertSame($bytes, PdfAscii::decode('ASCII85Decode', self::ascii85($bytes), 1000));
        }
        $sources = [
            '/FlateDecode' => self::withContents(self::ascii85($packed), '/Filter [/ASCII85Decode /FlateDecode] /DecodeParms [null << /Predictor 1 >>]'),
            '/Predictor 1' => self::withContents(self::ascii85($packed), '/Filter [/ASCII#385Decode /FlateDecode] /DecodeParms [null << /Predictor 1 >>]'),
            '/Filter [/FlateDecode]' => self::withContents(chunk_split(bin2hex($packed), 64).'>', '/Filter [/ASCIIHexDecode /FlateDecode]'),
        ];
        foreach ($sources as $kept => $source) {
            $clean = self::check($source)['bytes'] ?? '';
            $this->assertStringContainsString("\nstream\n{$packed}\nendstream", $clean);
            $this->assertStringContainsString($kept, $clean);
            $this->assertStringNotContainsString('/ASCII', $clean);
        }
        $plain = self::check(self::withContents(self::ascii85($drawing), '/Filter /ASCII85Decode'))['bytes'] ?? '';
        $this->assertStringContainsString($drawing, $plain);
        $this->assertStringNotContainsString('/Filter', $plain);
    }

    public function test_a_text_encoding_hides_nothing_from_the_checks(): void
    {
        $bomb = (string) gzcompress(str_repeat('0', 41 * 1024 * 1024), 9);
        $this->assertSame(['error' => PdfRebuild::BOMB], self::check(self::withContents(self::ascii85($bomb), '/Filter [/ASCII85Decode /FlateDecode]')));
        $this->assertSame(['error' => PdfRebuild::BOMB], self::check(self::withContents(self::ascii85(bin2hex($bomb)), '/Filter [/ASCII85Decode /ASCIIHexDecode /FlateDecode]')));
        // Two million times `z` is eight million bytes: more than the file may be.
        $this->assertSame(['error' => PdfRebuild::UNUSABLE], self::check(self::withContents(str_repeat('z', 2_000_000), '/Filter /ASCII85Decode')));
        $this->assertSame(['error' => PdfRebuild::UNUSABLE], self::check(self::withContents('rommel {}', '/Filter /ASCII85Decode')));
        // Behind another filter it cannot be taken off.
        $this->assertSame(['error' => PdfRebuild::UNSUPPORTED], self::check(self::withContents((string) gzcompress(self::ascii85('x')), '/Filter [/FlateDecode /ASCII85Decode]')));
        $this->assertSame(['error' => PdfRebuild::UNSUPPORTED], self::check(self::withContents(self::ascii85('x'), '/Filter [/ASCII85Decode /LZWDecode]')));
    }

    public function test_an_object_stream_that_cannot_be_read_is_refused_instead_of_losing_its_content(): void
    {
        // The font of the page sits in an object stream; without that object the page would silently lose its text.
        $packed = (string) gzcompress('8 0 << /Font << /F1 << /Type /Font /Subtype /Type1 /BaseFont /Helvetica >> >> >>');
        $file = static fn (string $data, string $filter): string => str_replace('trailer', '9 0 obj << /Type /ObjStm /N 1 /First 4 /Length '.strlen($data)." {$filter} >>\nstream\n{$data}\nendstream\nendobj\ntrailer", self::pdf(extra: '/Resources 8 0 R'));

        $this->assertStringContainsString('/Helvetica', self::check($file($packed, '/Filter /FlateDecode'))['bytes'] ?? '');
        $this->assertSame(['error' => PdfRebuild::UNREADABLE], self::check($file(self::ascii85($packed), '/Filter [/ASCII85Decode /FlateDecode]')));
        $this->assertSame(['error' => PdfRebuild::UNREADABLE], self::check($file(bin2hex($packed).'>', '/Filter [/ASCIIHexDecode /FlateDecode]')));
        $this->assertSame(['error' => PdfRebuild::UNREADABLE], self::check($file($packed, '/Filter /FlateDecode /DecodeParms << /Predictor 12 >>')));
    }

    public function test_damaged_text_encodings_are_refused(): void
    {
        foreach (['9jqo^~', '9jqo^a~>', 'uuuuu~>', '9jz~>', '9jqo{~>'] as $damaged) {
            $this->assertNull(PdfAscii::decode('ASCII85Decode', $damaged, 100), $damaged);
        }
        $this->assertNull(PdfAscii::decode('ASCIIHexDecode', '12xy>', 100));
        $this->assertSame("\x12\x30", PdfAscii::decode('ASCIIHexDecode', '12 3>', 100));
        $this->assertNull(PdfAscii::decode('LZWDecode', 'x', 100));
    }

    public function test_a_decompression_bomb_is_refused_before_parsing(): void
    {
        $bomb = (string) gzcompress(str_repeat('0', 41 * 1024 * 1024), 9);
        $pdf = self::pdf(extra: '/Contents 9 0 R');
        $pdf = str_replace('trailer', '9 0 obj << /Length '.strlen($bomb)." /Filter /FlateDecode >>\nstream\n{$bomb}\nendstream\nendobj\ntrailer", $pdf);
        $this->assertSame(['error' => PdfRebuild::BOMB], self::check($pdf));
        $this->assertFalse(PdfRebuild::streamsWithinLimits("stream\nzonder einde"));
    }

    public function test_deeply_nested_objects_are_refused_without_exhausting_the_stack(): void
    {
        // A page that nests arrays and dictionaries far past the reader's depth limit cannot be read.
        $deep = str_repeat('[', 5000).str_repeat(']', 5000);
        $this->assertArrayHasKey('error', self::check(self::pdf(extra: "/X {$deep}")));
        $dicts = str_repeat('<< /A ', 5000).'1'.str_repeat(' >>', 5000);
        $this->assertArrayHasKey('error', self::check(self::pdf(extra: "/X {$dicts}")));
        // Nesting within the limit stays readable.
        $shallow = str_repeat('[', 60).str_repeat(']', 60);
        $this->assertSame(1, self::check(self::pdf(extra: "/X {$shallow}"))['pages'] ?? null);
        // A deep object that no page uses is skipped; the rest of the file still counts.
        $pdf = str_replace('trailer', "9 0 obj {$deep} endobj\ntrailer", self::pdf());
        $this->assertSame(1, self::check($pdf)['pages'] ?? null);
    }

    public function test_the_too_large_message_follows_the_limit(): void
    {
        $this->assertSame('Het document is te groot (hoogstens 10 MB).', PdfRebuild::tooLarge('Het document', 10 * 1024 * 1024));
    }
}
