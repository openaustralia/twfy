requires 'DBI';
requires 'DBD::mysql', '4.032';
requires 'HTML::Entities';
requires 'LWP::Simple';
requires 'URI';
requires 'XML::RSS';
requires 'XML::Simple';
requires 'XML::Twig';

on 'develop' => sub {
    requires 'Perl::Critic';
};
