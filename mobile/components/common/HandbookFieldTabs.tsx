import type { HandbookField } from '@/hooks/useHandbook';
import { CategoryPills } from './CategoryPills';
import { HandbookFieldIcon } from './HandbookFieldIcon';

export function HandbookFieldTabs({ fields, value, allLabel, onChange, inBottomSheet = false }: {
  fields: HandbookField[];
  value?: string;
  allLabel: string;
  onChange: (id?: string) => void;
  inBottomSheet?: boolean;
}) {
  return (
    <CategoryPills
      items={fields}
      value={value}
      onChange={onChange}
      allLabel={allLabel}
      inBottomSheet={inBottomSheet}
      renderIcon={(field, color) => <HandbookFieldIcon icon={field.icon} size={15} color={color} />}
    />
  );
}
