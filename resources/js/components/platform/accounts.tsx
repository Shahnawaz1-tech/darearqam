import { PayDetails } from '@/components/finance/how-to-pay';

export type PlatformAccount = {
    id: number;
    /** A bank, or a wallet such as JazzCash. */
    name: string;
    account_title: string;
    account_number: string | null;
    iban: string | null;
};

/** One account madrasas can pay into, under the name of its bank or wallet. */
export function AccountDetails({ account }: { account: PlatformAccount }) {
    return (
        <>
            <h3 className="mb-2 font-semibold break-words">
                <bdi>{account.name}</bdi>
            </h3>
            <PayDetails
                account={{
                    bankName: null,
                    title: account.account_title,
                    accountNumber: account.account_number,
                    iban: account.iban,
                    raastId: null,
                    qrUrl: null,
                }}
            />
        </>
    );
}
