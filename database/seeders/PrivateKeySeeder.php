<?php

namespace Database\Seeders;

use App\Models\PrivateKey;
use Illuminate\Database\Seeder;

class PrivateKeySeeder extends Seeder
{
    public function run(): void
    {
        $testingHostKey = base_path('.dev/testing-host-key');
        if (! app()->runningUnitTests() && ! is_file($testingHostKey)) {
            throw new \RuntimeException('Run ./scripts/dev start once to generate the local testing-host SSH key.');
        }

        PrivateKey::create([
            'uuid' => 'ssh', 'team_id' => 0, 'name' => 'Testing Host Key',
            'description' => 'Local development testing-host key',
            'private_key' => app()->runningUnitTests() ? generateSSHKey()['private'] : file_get_contents($testingHostKey),
        ]);

        $githubAppKey = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        if ($githubAppKey === false || ! openssl_pkey_export($githubAppKey, $privateKey)) {
            throw new \RuntimeException('Could not generate a development GitHub App key.');
        }

        PrivateKey::create([
            'uuid' => 'github-key', 'team_id' => 0, 'name' => 'development-github-app',
            'description' => 'Generated development GitHub App key', 'private_key' => $privateKey,
            'is_git_related' => true,
        ]);
    }
}
