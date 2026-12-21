import { DataListScreen } from '@/components/common/DataListScreen';
import { Enalog } from '@/services/enalog';

export default function NarudzbeScreen() {
  return (
    <DataListScreen
      queryKey="orders"
      title="Narudžbe"
      subtitle="Narudžbe kupaca iz Pantheona"
      load={signal => Enalog.orders(signal)}
    />
  );
}
