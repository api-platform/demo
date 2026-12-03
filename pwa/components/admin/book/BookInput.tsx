import {SyntheticEvent, useMemo, useRef, useState} from "react";
import Autocomplete from "@mui/material/Autocomplete";
import {debounce} from "@mui/material";
import {TextInput, type TextInputProps, useInput} from "react-admin";
import {useQuery} from "@tanstack/react-query";
import {useWatch} from "react-hook-form";

import {fetchApi, type FetchResponse} from "../../../utils/dataAccess";
import {type PagedCollection} from "../../../types/collection";
import {useAccessToken} from "../../../hooks/useAuth";

interface Result {
  title: string;
  author: string;
  value: string;
}

interface BookReference {
  book: string;
  title: string;
  author?: string;
}

interface BookInputProps extends Omit<TextInputProps, "source"> {
  title?: string;
  author?: string;
}

const fetchBookReferences = async (
  query: string,
  accessToken: string | null,
  signal?: AbortSignal | undefined
): Promise<Array<Result>> => {
  try {
    const response: FetchResponse<PagedCollection<BookReference>> | undefined = await fetchApi(
      `/admin/book_references?search=${encodeURIComponent(query.replace(/ - /, " "))}`,
      { signal },
      accessToken
    );

    return (response?.data["member"] ?? [])
      .filter(({ author }) => !!author)
      .map(({ book, title, author }): Result => ({
        title,
        author: author as string,
        value: book,
      }));
  } catch (error) {
    console.error(error);

    return Promise.resolve([]);
  }
};

export const BookInput = (props: BookInputProps) => {
  const {
    field: { ref, ...field },
  } = useInput({ ...props, source: "book" });
  const title = useWatch({ name: "title" });
  const author = useWatch({ name: "author" });
  const controller = useRef<AbortController | undefined>(undefined);
  const { accessToken } = useAccessToken();
  const [searchQuery, setSearchQuery] = useState<string>("");
  const [value, setValue] = useState<Result | null | undefined>(
    !!title && !!author && !!field.value
      ? { title: title, author: author, value: field.value }
      : undefined
  );
  const { isLoading, data, isFetched } = useQuery({
    queryKey: ["search", searchQuery],
    queryFn: async () => {
      if (controller.current) {
        controller.current.abort();
      }
      controller.current = new AbortController();

      return await fetchBookReferences(
        searchQuery,
        accessToken,
        controller.current.signal
      );
    },
    enabled: !!searchQuery && !!accessToken,
  });
  const onInputChange = useMemo(
    () =>
      debounce(
        (event: SyntheticEvent, value: string) => setSearchQuery(value),
        400
      ),
    []
  );
  const onChange = (
    event: SyntheticEvent,
    value: Result | null | undefined
  ) => {
    field.onChange(value?.value);
    setValue(value);
  };

  return (
    <Autocomplete
      value={value}
      options={!isFetched ? (!!value ? [value] : []) : data ?? []}
      isOptionEqualToValue={(option, val) =>
        option?.value === (val?.value || value?.value)
      }
      onChange={onChange}
      onInputChange={onInputChange}
      getOptionLabel={(option: Result | undefined) =>
        !!option ? `${option.title} - ${option.author}` : "No options"
      }
      style={{ width: 500 }}
      loading={isLoading}
      renderInput={(params) => (
        <TextInput
          {...params}
          {...field}
          {...props}
          source="book"
          label="Book Reference"
        />
      )}
    />
  );
};
BookInput.displayName = "BookInput";
