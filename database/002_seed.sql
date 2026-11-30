-- SAMPLE data for development only. Prices are placeholders, NOT real SRPs.
insert into ingredients (name, unit, category) values
  ('Rice','kg','grains'),('Egg','pc','protein'),('Tofu','pack','protein'),
  ('Chicken breast','kg','protein'),('Garlic','kg','produce'),('Onion','kg','produce'),
  ('Cooking oil','l','pantry'),('Soy sauce','bottle','pantry'),('Sardines','can','canned'),
  ('Kangkong','bundle','produce'),('Tomato','kg','produce');

insert into ingredient_prices (ingredient_id, srp_min, srp_max, source)
select i.id, v.lo, v.hi, 'sample data' from ingredients i
join (values
  ('Rice',55,60),('Egg',8,10),('Tofu',20,25),('Chicken breast',230,260),('Garlic',120,180),
  ('Onion',90,140),('Cooking oil',110,130),('Soy sauce',20,30),('Sardines',22,28),
  ('Kangkong',15,20),('Tomato',70,100)
) as v(name, lo, hi) on v.name = i.name;
