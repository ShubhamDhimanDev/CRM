import { useCurrency } from '@/hooks/use-currency';
import { documentCurrency, formatMoney } from '@/lib/money';

type Props = {
    /** As the server sent it ("1234.5000"). */
    amount: string;
    /** The code of a document's own currency; otherwise the install's. */
    currency?: string;
};

export function Money({ amount, currency: code }: Props) {
    const install = useCurrency();
    const currency = code ? documentCurrency(code, install) : install;

    return (
        <span className="whitespace-nowrap tabular-nums">
            {formatMoney(amount, currency)}
        </span>
    );
}
