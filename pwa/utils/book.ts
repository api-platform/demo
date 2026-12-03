import slugify from "slugify";

import { type Book } from "../types/Book";

interface OrderFilter {
  title: string;
}

export interface FiltersProps {
  author?: string | undefined;
  title?: string | undefined;
  condition?: string | string[] | undefined;
  order?: OrderFilter | undefined;
  page?: number | undefined;
}

export const normalizeBook = <TData extends Book>(book: TData): TData => ({
  ...book,
  id: book["@id"]?.replace("/books/", ""),
  slug: slugify(`${book["title"]}-${book["author"]}`, { lower: true, trim: true, remove: /[*+~.(),;'"!:@]/g }),
});

const filterObject = (object: object) => Object.fromEntries(Object.entries(object).filter(([, value]) => {
  return typeof value === "object" ? Object.keys(value).length > 0 : value?.toString().length > 0;
}));

export const buildUriFromFilters = (uri: string, filters: FiltersProps): string => {
  // remove empty filters
  filters = filterObject(filters);

  const params = new URLSearchParams();
  Object.keys(filters).forEach((filter: string) => {
    // @ts-expect-error Ignore Eslint error
    const value = filters[filter];
    if (typeof value === "string" || typeof value === "number") {
      params.append(filter, value.toString());
    } else if (Array.isArray(value)) {
      value.forEach((v: string) => {
        params.append(`${filter}[]`, v);
      });
    } else if (typeof value === "object") {
      // @ts-expect-error Ignore Eslint error
      Object.entries(value).forEach(([k, v]) => params.append(`${filter}[${k}]`, v));
    }
  });

  return `${uri}${params.size === 0 ? "" : `?${params.toString()}`}`;
};
