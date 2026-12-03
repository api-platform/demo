import { type Item } from "./item";

export class Book implements Item {
  public "@id"?: string;

  constructor(
    public book: string,
    public title: string,
    public condition: string,
    public reviews: string,
    public author?: string,
    public rating?: number,
    _id?: string,
    public id?: string,
    public slug?: string,
    public image?: string,
    public description?: string,
    public datePublished?: string,
  ) {
    this["@id"] = _id;
  }
}
