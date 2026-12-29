<?php

namespace App\Support;

use Illuminate\Session\EncryptedStore;
use Illuminate\Session\SessionManager;

/**
 * Ön kapı (karar #158): müşteri portunun giriş istekleri yönetici havuzunda işlenir; oturum ise müşteri
 * sürecinin okuyacağı customer_sessions tablosuna, müşteri sürecinin anahtarıyla şifrelenerek yazılır.
 * Uygulamanın kendi anahtarı (veritabanındaki 2FA sırları, SMTP parolası vb.) değişmez.
 */
class CustomerSessionManager extends SessionManager
{
    protected function buildEncryptedSession($handler)
    {
        return new EncryptedStore(
            $this->config->get('session.cookie'),
            $handler,
            $this->container['np.customer.encrypter'],
            $id = null,
            $this->config->get('session.serialization', 'php'),
        );
    }
}
