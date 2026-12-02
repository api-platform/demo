<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261202073353 extends AbstractMigration
{
    #[\Override]
    public function getDescription(): string
    {
        return 'Drop the DC2Type column comments, which DBAL 4 no longer uses';
    }

    #[\Override]
    public function up(Schema $schema): void
    {
        $this->addSql("COMMENT ON COLUMN book.id IS ''");
        $this->addSql("COMMENT ON COLUMN bookmark.id IS ''");
        $this->addSql("COMMENT ON COLUMN bookmark.user_id IS ''");
        $this->addSql("COMMENT ON COLUMN bookmark.book_id IS ''");
        $this->addSql("COMMENT ON COLUMN bookmark.bookmarked_at IS ''");
        $this->addSql("COMMENT ON COLUMN parchment.id IS ''");
        $this->addSql("COMMENT ON COLUMN review.id IS ''");
        $this->addSql("COMMENT ON COLUMN review.user_id IS ''");
        $this->addSql("COMMENT ON COLUMN review.book_id IS ''");
        $this->addSql("COMMENT ON COLUMN review.published_at IS ''");
        $this->addSql("COMMENT ON COLUMN \"user\".id IS ''");
    }

    #[\Override]
    public function down(Schema $schema): void
    {
        $this->addSql("COMMENT ON COLUMN book.id IS '(DC2Type:uuid)'");
        $this->addSql("COMMENT ON COLUMN bookmark.id IS '(DC2Type:uuid)'");
        $this->addSql("COMMENT ON COLUMN bookmark.user_id IS '(DC2Type:uuid)'");
        $this->addSql("COMMENT ON COLUMN bookmark.book_id IS '(DC2Type:uuid)'");
        $this->addSql("COMMENT ON COLUMN bookmark.bookmarked_at IS '(DC2Type:datetime_immutable)'");
        $this->addSql("COMMENT ON COLUMN parchment.id IS '(DC2Type:uuid)'");
        $this->addSql("COMMENT ON COLUMN review.id IS '(DC2Type:uuid)'");
        $this->addSql("COMMENT ON COLUMN review.user_id IS '(DC2Type:uuid)'");
        $this->addSql("COMMENT ON COLUMN review.book_id IS '(DC2Type:uuid)'");
        $this->addSql("COMMENT ON COLUMN review.published_at IS '(DC2Type:datetime_immutable)'");
        $this->addSql("COMMENT ON COLUMN \"user\".id IS '(DC2Type:uuid)'");
    }
}
