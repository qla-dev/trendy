import { DataListScreen } from '@/components/common/DataListScreen';
import { Enalog } from '@/services/enalog';

export default function NarudzbeScreen() {
  return (
    <DataListScreen
      queryKey="mobile-orders"
      title="Narudžbe"
      kind="orders"
      load={Enalog.orders}
    />
  );
}
