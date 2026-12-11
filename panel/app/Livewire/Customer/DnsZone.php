<?php

namespace App\Livewire\Customer;

use App\Livewire\Dns\Zone as RootZone;
use Livewire\Attributes\Layout;

/** Müşterinin DNS bölge düzenleyicisi (karar #90): root düzenleyicisi; bölge sahipliğini CustomerCore denetler. */
#[Layout('layouts::user')]
class DnsZone extends RootZone {}
