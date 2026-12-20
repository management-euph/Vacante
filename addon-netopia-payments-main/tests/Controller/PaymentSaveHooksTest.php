<?php

declare(strict_types=1);

namespace Netopia\CsCart\Tests\Controller;

use Netopia\CsCart\Config\Credentials;
use Netopia\Payment2\Enum\PaymentMode;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use Tygh\Registry;

/**
 * Saving the NETOPIA payment method, as CS-Cart does it: the form posts each
 * key's text but not its file's name, update_payment_pre runs, CS-Cart
 * replaces processor_params with what was posted (fn_update_payment), then
 * update_payment_post runs.
 *
 * Before update_payment_pre, every Save after an upload dropped the file
 * names: "Delete key file" then removed nothing, the key showed as pasted,
 * the POS signature read from the file name was lost, and the file stayed on
 * disk.
 */
#[CoversNothing]
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class PaymentSaveHooksTest extends TestCase
{
    private const int PAYMENT_ID = 12;

    private const string SIGNATURE = 'AAAA-BBBB-CCCC-DDDD-EEEE';

    private const string PUB_FILE = 'sandbox.AAAA-BBBB-CCCC-DDDD-EEEE.public.cer';

    private const string PRIV_FILE = 'sandbox.AAAA-BBBB-CCCC-DDDD-EEEEprivate.key';

    private const string PUB = "-----BEGIN CERTIFICATE-----\nSANDBOX-PUBLIC\n-----END CERTIFICATE-----";

    private const string PRIV = "-----BEGIN PRIVATE KEY-----\nSANDBOX-PRIVATE\n-----END PRIVATE KEY-----";

    private string $root = '';

    private string $keysDir = '';

    protected function setUp(): void
    {
        require_once __DIR__ . '/payment_save_stubs.php';

        $this->root = sys_get_temp_dir() . '/netopia_save_' . bin2hex(random_bytes(6));
        $this->keysDir = $this->root . '/netopia_payments/keys/' . self::PAYMENT_ID . '/';
        mkdir($this->keysDir, 0o750, true);
        file_put_contents($this->keysDir . self::PUB_FILE, self::PUB . "\n");
        file_put_contents($this->keysDir . self::PRIV_FILE, self::PRIV . "\n");
        Registry::$values = ['config.dir.addons' => $this->root . '/', 'config.dir.var' => $this->root];
        $_POST = [];
        $_FILES = [];
    }

    protected function tearDown(): void
    {
        foreach (glob($this->keysDir . '{,.}*', GLOB_BRACE) ?: [] as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
    }

    public function testASaveKeepsTheUploadedFilesAndThePosSignatureTheirNamesCarry(): void
    {
        $this->store($this->uploaded());

        $params = $this->save($this->posted());

        self::assertSame(self::PUB_FILE, $params['sandbox_public_key_file'] ?? null);
        self::assertSame(self::PRIV_FILE, $params['sandbox_private_key_file'] ?? null);
        self::assertSame(self::SIGNATURE, Credentials::forMode($params, PaymentMode::Sandbox)['pos_signature']);
        self::assertFileExists($this->keysDir . self::PUB_FILE);
    }

    public function testASaveFromABrowserKeepsTheFilesAndTheirNames(): void
    {
        // A browser posts the paste boxes with Windows line endings (CRLF);
        // the files have plain ones. This Save used to drop the names and
        // delete the files.
        $this->store($this->uploaded());
        $posted = $this->posted();
        $posted['sandbox_public_key'] = str_replace("\n", "\r\n", self::PUB);
        $posted['sandbox_private_key'] = str_replace("\n", "\r\n", self::PRIV);

        $params = $this->save($posted);

        self::assertSame(self::PUB_FILE, $params['sandbox_public_key_file'] ?? null);
        self::assertSame(self::PRIV_FILE, $params['sandbox_private_key_file'] ?? null);
        self::assertFileExists($this->keysDir . self::PUB_FILE);
        self::assertFileExists($this->keysDir . self::PRIV_FILE);
    }

    public function testAStoreWhoseFileNamesAnEarlierSaveDroppedGetsThemBack(): void
    {
        // What the bug left: the texts, no file names, the files still on disk.
        $this->store($this->posted());

        $params = $this->save($this->posted());

        self::assertSame(self::PUB_FILE, $params['sandbox_public_key_file'] ?? null);
        self::assertSame(self::SIGNATURE, Credentials::forMode($params, PaymentMode::Sandbox)['pos_signature']);
    }

    public function testRemoveDeletesTheFileAndTheTextOfAnUploadedKey(): void
    {
        $this->store($this->uploaded());
        $_POST = ['delete_netopia_sandbox_public_key' => '1', 'delete_netopia_sandbox_private_key' => '1'];

        // The paste boxes still post the keys' text.
        $params = $this->save($this->posted());

        self::assertSame('', $params['sandbox_public_key'] ?? null);
        self::assertSame('', $params['sandbox_public_key_file'] ?? null);
        self::assertSame('', $params['sandbox_private_key'] ?? null);
        self::assertFileDoesNotExist($this->keysDir . self::PUB_FILE);
        self::assertFileDoesNotExist($this->keysDir . self::PRIV_FILE);
        self::assertContains('netopia_key_removed', array_map(
            static fn (array $n): string => strtok($n['message'], ' ') ?: '',
            PaymentSaveStore::$notifications,
        ));
    }

    public function testRemoveClearsAPastedKey(): void
    {
        unlink($this->keysDir . self::PUB_FILE);
        $this->store(['mode' => 'sandbox', 'sandbox_public_key' => self::PUB]);
        $_POST = ['delete_netopia_sandbox_public_key' => '1'];

        $params = $this->save(['mode' => 'sandbox', 'sandbox_public_key' => self::PUB]);

        self::assertSame('', $params['sandbox_public_key'] ?? null);
    }

    public function testKeyFilesNoSlotNamesAreTidiedUp(): void
    {
        file_put_contents($this->keysDir . 'sandbox.OLD1-OLD2-OLD3-OLD4-OLD5.public.cer', 'OLD KEY');
        file_put_contents($this->keysDir . '.htaccess', "Order Deny,Allow\nDeny from all\n");
        $this->store($this->uploaded());

        $this->save($this->posted());

        self::assertFileDoesNotExist($this->keysDir . 'sandbox.OLD1-OLD2-OLD3-OLD4-OLD5.public.cer');
        self::assertFileExists($this->keysDir . self::PUB_FILE);
        self::assertFileExists($this->keysDir . '.htaccess');
    }

    /** @return array<string, mixed> the params as stored after an upload */
    private function uploaded(): array
    {
        return $this->posted() + ['sandbox_public_key_file' => self::PUB_FILE, 'sandbox_private_key_file' => self::PRIV_FILE];
    }

    /** @return array<string, mixed> what the settings form posts */
    private function posted(): array
    {
        return [
            'mode' => 'sandbox',
            'sandbox_api_key' => 'ApiKey_sandbox',
            'sandbox_pos_signature' => '',
            'sandbox_public_key' => self::PUB,
            'sandbox_private_key' => self::PRIV,
        ];
    }

    /** @param array<string, mixed> $params */
    private function store(array $params): void
    {
        PaymentSaveStore::$payments[self::PAYMENT_ID] = serialize($params);
    }

    /**
     * One Save, as fn_update_payment() runs it.
     *
     * @param array<string, mixed> $posted
     * @return array<string, mixed> the processor_params stored afterwards
     */
    private function save(array $posted): array
    {
        $paymentData = ['processor_id' => PaymentSaveStore::PROCESSOR_ID, 'processor_params' => $posted];
        fn_netopia_payments_update_payment_pre($paymentData, self::PAYMENT_ID);

        // fn_update_payment(): processor_params replaced by what was posted.
        PaymentSaveStore::$payments[self::PAYMENT_ID] = serialize($paymentData['processor_params']);
        fn_netopia_payments_update_payment_post($paymentData, self::PAYMENT_ID);

        $stored = unserialize(PaymentSaveStore::$payments[self::PAYMENT_ID], ['allowed_classes' => false]);
        self::assertIsArray($stored);

        /** @var array<string, mixed> $stored */
        return $stored;
    }
}
