<?php

namespace App\Enums;

use App\Services\Gateways\EasypaisaGateway;
use App\Services\Gateways\GatewayDriver;
use App\Services\Gateways\JazzCashGateway;
use App\Services\Gateways\SafepayGateway;

/** The payment gateways this software can work with. */
enum OnlineGateway: string
{
    case Safepay = 'safepay';
    case JazzCash = 'jazzcash';
    case Easypaisa = 'easypaisa';

    /** Its own name, the same in every language. */
    public function label(): string
    {
        return $this->name;
    }

    /** How the money moves, in the words of the payments list. */
    public function method(): string
    {
        return $this === self::Safepay ? 'card' : 'mobile';
    }

    /** Asks the payer to agree on the phone instead of opening a page. */
    public function needsPhone(): bool
    {
        return $this === self::Easypaisa;
    }

    /** Its driver was written from its own guide. The other guides are only open to merchants. */
    public function hasGuide(): bool
    {
        return $this === self::Safepay;
    }

    public function driver(): GatewayDriver
    {
        return app(match ($this) {
            self::Safepay => SafepayGateway::class,
            self::JazzCash => JazzCashGateway::class,
            self::Easypaisa => EasypaisaGateway::class,
        });
    }
}
